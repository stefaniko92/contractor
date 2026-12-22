<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    public function rules(): array
    {
        $password = ['required', 'confirmed', 'string', Password::defaults()];

        return match ($this->path()) {
            'admin/login' => ['email' => 'required|email', 'password' => 'required|string', 'remember' => 'boolean'],
            'admin/register' => ['name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users', 'password' => $password, 'citizenship' => 'required|string|max:100', 'language' => 'required|in:sr,en,ru', 'plan' => 'nullable|in:free,basic_monthly,basic_yearly'],
            'admin/password-reset/request' => ['email' => 'required|email'],
            'admin/password-reset/reset' => ['email' => 'required|email', 'token' => 'required|string', 'password' => $password],
            'admin/change-password' => ['current_password' => 'required|string|current_password', 'password' => $password],
            'admin/preferences' => ['guide' => 'sometimes|boolean', 'language' => 'sometimes|in:sr,en,ru'],
        };
    }
}
