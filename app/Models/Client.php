<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = [
        'user_id',
        'company_name',
        'tax_id',
        'jbkjs',
        'address',
        'email',
        'phone',
        'notes',
        'is_domestic',
        'client_type',
        'default_place_of_sale',
        'payment_days',
        'city',
        'country',
        'vat_number',
        'registration_number',
        'currency',
        'efaktura_verified',
        'efaktura_verified_at',
        'efaktura_status',
        'efaktura_verification_error',
        'allow_efaktura_bypass',
    ];

    protected $casts = [
        // Removed 'is_domestic' => 'boolean' cast to work properly with integer radio options
        'efaktura_verified' => 'boolean',
        'efaktura_verified_at' => 'datetime',
        'allow_efaktura_bypass' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
