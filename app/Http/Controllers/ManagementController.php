<?php

namespace App\Http\Controllers;

use App\Models\EfakturaInvoice;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Cashier\Subscription;

class ManagementController extends Controller
{
    public function operations()
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        return Inertia::render('Management', ['operations' => $this->getOperations()]);
    }

    public function subscriptions(?string $id = null)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $rows = Subscription::with('owner:id,name,email')->latest()->get(['id', 'user_id', 'type', 'stripe_status', 'stripe_id', 'stripe_price', 'ends_at', 'trial_ends_at', 'created_at']);
        if ($id && $id !== 'create') {
            abort_unless($rows->find($id), 404);
        }

        return Inertia::render('Management', [
            'selected' => $id, 'members' => User::orderBy('name')->get(['id', 'name', 'email']),
            'subscriptions' => $rows->each(fn ($row) => $row->can_delete = ! $row->valid()),
        ]);
    }

    public function saveSubscription(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $record = $request->filled('id') ? Subscription::findOrFail($request->integer('id')) : new Subscription;
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'type' => 'required|string|max:100',
            'stripe_id' => ['required', 'string', 'max:255', Rule::unique('subscriptions')->ignore($record)],
            'stripe_status' => 'required|in:trialing,active,canceled,past_due,incomplete,incomplete_expired,unpaid,paused',
            'stripe_price' => 'nullable|string|max:255',
            'ends_at' => 'nullable|date_format:Y-m-d',
            'trial_ends_at' => 'nullable|date_format:Y-m-d',
        ]);
        if ($record->exists) {
            abort_unless($record->user_id == $data['user_id'] && $record->stripe_id === $data['stripe_id'], 403);
        }
        $record->forceFill($data)->save();

        return redirect('/admin/subscriptions')->with('notice', __('Lokalna evidencija pretplate je sačuvana.'));
    }

    public function deleteSubscription(Request $request, int $id)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return DB::transaction(function () use ($id) {
            $subscription = Subscription::lockForUpdate()->findOrFail($id);
            if ($subscription->valid()) {
                return back()->with('notice', __('Aktivna pretplata se ne može obrisati.'));
            }
            $subscription->items()->delete();
            $subscription->delete();

            return redirect('/admin/subscriptions')->with('notice', __('Zapis je obrisan.'));
        });
    }

    private function emptyAccounts(): Builder
    {
        $query = User::query()->whereNull('stripe_id');
        foreach (['subscriptions', 'invoices', 'user_companies', 'clients', 'documents', 'incomes', 'obligations', 'tax_resolutions', 'tax_obligations', 'kpo_entries', 'kpo_uploads', 'sef_efaktura_settings', 'efaktura_invoices'] as $table) {
            $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from($table)->whereColumn($table.'.user_id', 'users.id'));
        }

        return $query;
    }

    public function bulkDelete(Request $request, string $area)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'confirmation' => 'required|in:OBRIŠI',
            'rows' => 'required|array|min:1|max:25',
            'rows.*.id' => 'required|distinct|integer|min:1',
            'rows.*.identity' => 'required|string|max:255',
        ]);
        DB::transaction(function () use ($area, $data) {
            foreach (collect($data['rows'])->sortBy('id') as $row) {
                if ($area === 'users') {
                    $record = $this->emptyAccounts()->where('is_admin', false)->lockForUpdate()->find($row['id']);
                    $allowed = $record && $record->email === $row['identity'];
                } else {
                    $record = Subscription::lockForUpdate()->find($row['id']);
                    $allowed = $record && ! $record->valid() && $record->stripe_id === $row['identity'];
                }
                if (! $allowed) {
                    throw ValidationException::withMessages(['rows' => __('Izbor sadrži zaštićen ili promenjen zapis. Ništa nije obrisano.')]);
                }
                if ($record instanceof Subscription) {
                    $record->items()->delete();
                }
                $record->delete();
            }
        });

        return back()->with('notice', __('Obrisano zapisa ·').' '.count($data['rows']));
    }

    public function deleteUser(Request $request, int $id)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return DB::transaction(function () use ($id, $request) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_if($user->isAdmin() || $user->is($request->user()), 403);
            $request->validate(['email' => ['required', Rule::in([$user->email])]]);
            if (! $this->emptyAccounts()->whereKey($id)->exists()) {
                return back()->with('notice', __('Nalog ima povezane podatke i ne može se obrisati.'));
            }
            $user->delete();

            return redirect('/admin/users')->with('notice', __('Nalog je obrisan.'));
        });
    }

    public function users(Request $request, ?string $id = null)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $users = User::query()->latest()->select(['id', 'name', 'email', 'is_admin', 'is_grandfathered', 'company_name', 'tax_id', 'phone', 'address', 'default_currency', 'swift_code', 'iban', 'email_verified_at', 'created_at', 'stripe_id', 'pm_last_four', 'pm_type', 'trial_ends_at'])
            ->with(['subscriptions', 'userCompany:id,user_id,company_name,company_tax_id'])
            ->withCount(['invoices as monthly_invoices' => fn ($q) => $q->where('invoice_document_type', 'faktura')->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])])
            ->get();
        if ($id !== null && $id !== 'create') {
            abort_unless($users->find($id), 404);
        }
        $empty = $this->emptyAccounts()->pluck('id')->flip();
        foreach ($users as $user) {
            $user->verified_at = $user->email_verified_at?->format('Y-m-d\TH:i:s');
            $user->plan = $user->is_grandfathered ? 'legacy' : ($user->hasPaidSubscription() ? 'paid' : 'free');
            $user->business = $user->userCompany?->company_name ?: $user->company_name;
            $user->pib = $user->userCompany?->company_tax_id ?: $user->tax_id;
            $user->can_delete = ! $user->is_admin && $empty->has($user->id);
            $user->unsetRelations();
        }

        return Inertia::render('Management', ['selected' => $id, 'users' => $users, 'limit' => config('subscriptions.free_limits.monthly_invoices')]);
    }

    public function save(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $user = $request->filled('id') ? User::findOrFail($request->integer('id')) : new User;
        $data = $request->validate(['name' => 'required|string|max:255', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)], 'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:8'], 'verified_at' => 'sometimes|nullable|date_format:Y-m-d\TH:i:s,Y-m-d\TH:i|before_or_equal:now', 'is_admin' => 'required|boolean', 'is_grandfathered' => 'required|boolean', 'default_currency' => 'required|string|size:3', ...array_fill_keys(['company_name', 'tax_id', 'phone', 'address', 'swift_code', 'iban'], 'nullable|string|max:255')]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        abort_if($user->is($request->user()) && ! $data['is_admin'], 403);
        if ($user->email !== $data['email']) {
            $user->email_verified_at = null;
        } elseif (array_key_exists('verified_at', $data)) {
            $user->email_verified_at = $data['verified_at'];
        }
        unset($data['verified_at']);
        $user->fill($data)->save();

        return redirect('/admin/users')->with('notice', __('Nalog je sačuvan.'));
    }

    public function getOperations(): array
    {
        $since = now()->subDays(30);
        $newUsers = User::query()->where('created_at', '>=', $since);
        $registered = (clone $newUsers)->count();
        $withCompany = (clone $newUsers)->whereHas('userCompany')->count();
        $withClient = (clone $newUsers)->whereHas('clients')->count();
        $withInvoice = (clone $newUsers)->whereHas('invoices', function ($query): void {
            $query->where('invoice_document_type', 'faktura');
        })->count();
        $issuedInvoice = (clone $newUsers)->whereHas('invoices', function ($query): void {
            $query
                ->where('invoice_document_type', 'faktura')
                ->whereIn('status', ['issued', 'sent', 'charged', 'uncharged']);
        })->count();

        return [
            'stats' => [
                'total_users' => User::query()->count(),
                'new_users' => $registered,
                'paid_users' => User::query()
                    ->where('is_grandfathered', false)
                    ->whereHas('subscriptions', function ($query): void {
                        $query
                            ->where('stripe_status', 'active')
                            ->where('stripe_id', 'not like', 'free_plan_%');
                    })
                    ->count(),
                'trials' => User::query()
                    ->whereHas('subscriptions', function ($query): void {
                        $query
                            ->where('stripe_status', 'trialing')
                            ->where('trial_ends_at', '>', now());
                    })
                    ->count(),
                'sef_failures' => EfakturaInvoice::query()
                    ->whereNotNull('last_error')
                    ->where('last_error_at', '>=', $since)
                    ->count(),
                'drafts_older_than_day' => Invoice::query()
                    ->where('invoice_document_type', 'faktura')
                    ->where('status', 'in_preparation')
                    ->where('created_at', '<=', now()->subDay())
                    ->count(),
            ],
            'funnel' => [
                $this->funnelStep(__('Registrovani korisnici'), $registered, $registered),
                $this->funnelStep(__('Uneli podatke o kompaniji'), $withCompany, $registered),
                $this->funnelStep(__('Dodali prvog klijenta'), $withClient, $registered),
                $this->funnelStep(__('Kreirali prvu fakturu'), $withInvoice, $registered),
                $this->funnelStep(__('Izdali prvu fakturu'), $issuedInvoice, $registered),
            ],
            'blockers' => $this->getBlockers($since),
            'drafts' => Invoice::query()
                ->with(['user:id,name', 'client:id,company_name'])
                ->where('invoice_document_type', 'faktura')
                ->where('status', 'in_preparation')
                ->where('created_at', '<=', now()->subDay())
                ->oldest('created_at')
                ->limit(8)
                ->get()
                ->map(fn (Invoice $invoice): array => [
                    'invoice_number' => $invoice->invoice_number,
                    'user' => $invoice->user->name,
                    'client' => $invoice->client?->company_name ?? __('Bez klijenta'),
                    'age' => $invoice->created_at->diffForHumans(),
                    'url' => '/admin/users/'.$invoice->user_id.'/edit',
                ]),
            'sef_failures' => EfakturaInvoice::query()
                ->with(['user:id,name', 'invoice:id,invoice_number'])
                ->whereNotNull('last_error')
                ->where('last_error_at', '>=', $since)
                ->latest('last_error_at')
                ->limit(8)
                ->get()
                ->map(fn (EfakturaInvoice $sefInvoice): array => [
                    'invoice_number' => $sefInvoice->invoice?->invoice_number ?? __('Obrisana faktura'),
                    'user' => $sefInvoice->user->name,
                    'status' => $sefInvoice->status,
                    'error' => str($sefInvoice->last_error)->squish()->limit(140),
                    'occurred_at' => $sefInvoice->last_error_at->diffForHumans(),
                    'url' => $sefInvoice->invoice
                        ? '/admin/users/'.$sefInvoice->user_id.'/edit'
                        : '/admin/users/'.$sefInvoice->user->id.'/edit',
                ]),
        ];
    }

    /**
     * @return Collection<int, array{step: string, name: string, email: string, created_at: string, url: string}>
     */
    protected function getBlockers(\DateTimeInterface $since): Collection
    {
        return collect([
            ...$this->blockerUsers(__('Nema podatke o kompaniji'), $since, fn ($query) => $query->whereDoesntHave('userCompany')),
            ...$this->blockerUsers(__('Nema nijednog klijenta'), $since, fn ($query) => $query->whereHas('userCompany')->whereDoesntHave('clients')),
            ...$this->blockerUsers(__('Nema nijednu fakturu'), $since, fn ($query) => $query->whereHas('clients')->whereDoesntHave('invoices', function ($query): void {
                $query->where('invoice_document_type', 'faktura');
            })),
        ])
            ->sortByDesc('created_at')
            ->take(12)
            ->values();
    }

    /**
     * @param  callable(Builder<User>): Builder<User>  $constraint
     * @return list<array{step: string, name: string, email: string, created_at: string, url: string}>
     */
    protected function blockerUsers(string $step, \DateTimeInterface $since, callable $constraint): array
    {
        return $constraint(User::query()->where('created_at', '>=', $since))
            ->latest('created_at')
            ->limit(4)
            ->get(['id', 'name', 'email', 'created_at'])
            ->map(fn (User $user): array => [
                'step' => $step,
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at->diffForHumans(),
                'url' => '/admin/users/'.$user->id.'/edit',
            ])
            ->all();
    }

    /**
     * @return array{label: string, count: int, rate: ?float}
     */
    protected function funnelStep(string $label, int $count, int $registered): array
    {
        return [
            'label' => $label,
            'count' => $count,
            'rate' => $registered === 0 ? null : round(($count / $registered) * 100, 1),
        ];
    }
}
