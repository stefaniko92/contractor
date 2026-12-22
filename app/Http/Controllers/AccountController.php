<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function page(Request $request): Response
    {
        return Inertia::render('Account', [
            'screen' => $request->path(),
            'token' => (string) $request->string('token'),
            'email' => (string) $request->string('email'),
            'plan' => (string) $request->string('plan', 'free'),
        ]);
    }

    public function login(AccountRequest $request): RedirectResponse
    {
        if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('Proveri adresu e-pošte i lozinku.')]);
        }
        $request->session()->regenerate();

        return redirect()->intended('/admin');
    }

    public function register(AccountRequest $request): RedirectResponse
    {
        $user = User::create($request->safe()->except('plan'));
        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect($request->filled('plan') && $request->plan !== 'free' ? '/admin/subscription-management?plan='.$request->plan : '/admin');
    }

    public function forgot(AccountRequest $request): RedirectResponse
    {
        Password::sendResetLink($request->only('email'));

        return back()->with('notice', __('Ako nalog postoji, poslali smo link za promenu lozinke.'));
    }

    public function reset(AccountRequest $request): RedirectResponse
    {
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('Link nije važeći. Zatraži novi link.')]);
        }

        return redirect('/admin/login')->with('notice', __('Lozinka je promenjena.'));
    }

    public function change(AccountRequest $request): RedirectResponse
    {
        $request->user()->update(['password' => $request->password]);
        $request->session()->regenerate();

        return back()->with('notice', __('Lozinka je promenjena.'));
    }

    public function preferences(AccountRequest $request): RedirectResponse
    {
        $user = $request->user();
        if ($request->boolean('guide')) {
            $user->onboarding_seen_at = now();
        }
        if ($request->filled('language')) {
            $user->language = $request->language;
        }
        $user->save();

        return redirect('/admin');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
