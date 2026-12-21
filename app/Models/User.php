<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'citizenship',
        'language',
        'password',
        'company_name',
        'tax_id',
        'address',
        'phone',
        'default_currency',
        'logo_path',
        'swift_code',
        'iban',
        'is_grandfathered',
        'is_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarding_seen_at' => 'datetime',
            'password' => 'hashed',
            'is_grandfathered' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Determine if the user can access the Filament admin panel
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Allow all registered users to access the admin panel
        // This is a multi-tenant app where each user manages their own data
        return true;
    }

    /**
     * Check if user is an admin
     */
    public function isAdmin(): bool
    {
        return $this->is_admin ?? false;
    }

    /**
     * Check if user has an active subscription or is grandfathered
     */
    public function hasActiveSubscriptionOrGrandfathered(): bool
    {
        return $this->is_grandfathered || $this->hasPaidSubscription();
    }

    /**
     * Check if user is on free plan
     */
    public function isOnFreePlan(): bool
    {
        return ! $this->is_grandfathered && ! $this->hasPaidSubscription();
    }

    public function hasPaidSubscription(): bool
    {
        $subscription = $this->subscription('default');

        return $subscription !== null
            && ! str_starts_with((string) $subscription->stripe_id, 'free_plan_')
            && $subscription->active();
    }

    /**
     * Get monthly invoice limit based on subscription
     */
    public function getMonthlyInvoiceLimit(): int
    {
        if ($this->is_grandfathered) {
            return PHP_INT_MAX; // Unlimited for grandfathered users
        }

        if ($this->hasPaidSubscription()) {
            return PHP_INT_MAX; // Unlimited for paid subscribers
        }

        return (int) config('subscriptions.free_limits.monthly_invoices');
    }

    /**
     * Get invoices count for current month
     */
    public function getMonthlyInvoiceCount(): int
    {
        return $this->invoices()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->where('invoice_document_type', 'faktura')
            ->count();
    }

    /**
     * Check if user can create more invoices this month
     */
    public function canCreateInvoice(): bool
    {
        return $this->getMonthlyInvoiceCount() < $this->getMonthlyInvoiceLimit();
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(Obligation::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function userCompany(): HasOne
    {
        return $this->hasOne(UserCompany::class);
    }

    public function companyOwner()
    {
        return $this->hasOneThrough(
            CompanyOwner::class,
            UserCompany::class,
            'user_id', // Foreign key on UserCompany table
            'user_company_id', // Foreign key on CompanyOwner table
            'id', // Local key on User table
            'id' // Local key on UserCompany table
        );
    }

    public function sefEfakturaSettings(): HasMany
    {
        return $this->hasMany(SefEfakturaSetting::class);
    }
}
