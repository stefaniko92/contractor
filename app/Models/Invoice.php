<?php

namespace App\Models;

use App\Services\UblXmlGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    protected $fillable = [
        'user_id',
        'client_id',
        'bank_account_id',
        'invoice_number',
        'amount',
        'description',
        'currency',
        'issue_date',
        'delivery_date',
        'due_date',
        'trading_place',
        'order_reference',
        'contract_reference',
        'lot_reference',
        'invoice_period_start_date',
        'invoice_period_end_date',
        'invoice_period_description_code',
        'status',
        'pdf_path',
        'invoice_type',
        'invoice_document_type',
        'is_storno',
        'original_invoice_id',
        'original_invoice_number',
        'original_invoice_date',
        'source_profaktura_id',
        'credit_note_reason',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'delivery_date' => 'date',
        'due_date' => 'date',
        'invoice_period_start_date' => 'date',
        'invoice_period_end_date' => 'date',
        'original_invoice_date' => 'date',
        'amount' => 'decimal:2',
        'is_storno' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function scopeTotalsByCurrency(Builder $query, int $userId): Builder
    {
        $payments = Income::query()->where('user_id', $userId)->select('invoice_id')
            ->selectRaw('SUM(amount) as received')->groupBy('invoice_id');

        return $query->where('invoices.user_id', $userId)->countsTowardsPausalIncome()->reorder()
            ->leftJoinSub($payments, 'payments', 'payments.invoice_id', '=', 'invoices.id')
            ->select('invoices.currency')
            ->selectRaw('SUM(invoices.amount) as billed')
            ->selectRaw("SUM(CASE WHEN invoices.status IN ('charged', 'paid') THEN invoices.amount ELSE COALESCE(payments.received, 0) END) as collected")
            ->groupBy('invoices.currency');
    }

    public function scopeCountsTowardsPausalIncome(Builder $query): Builder
    {
        return $query->whereIn('status', [
            'issued',
            'sent',
            'charged',
            'uncharged',
            'paid',
            'unpaid',
        ]);
    }

    /**
     * Get the original invoice if this is a storno invoice
     */
    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'original_invoice_id');
    }

    /**
     * Get all storno invoices for this invoice
     */
    public function stornoInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'original_invoice_id');
    }

    public function sourceProfaktura(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_profaktura_id');
    }

    public function advanceInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'source_profaktura_id')
            ->where('invoice_document_type', 'avansna_faktura');
    }

    public function advanceApplications(): HasMany
    {
        return $this->hasMany(InvoiceAdvanceApplication::class);
    }

    public function advanceApplicationsAsAdvance(): HasMany
    {
        return $this->hasMany(InvoiceAdvanceApplication::class, 'advance_invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'original_invoice_id')
            ->where('invoice_document_type', 'knjizno_odobrenje');
    }

    /**
     * Get the eFaktura invoice record for this invoice
     */
    public function efakturaInvoice(): HasOne
    {
        return $this->hasOne(EfakturaInvoice::class);
    }

    /**
     * Generate UBL XML for this invoice to send to eFaktura
     */
    public function generateUblXml(): string
    {
        $generator = new UblXmlGenerator;

        return $generator->generate($this);
    }

    public static function generateInvoiceNumber(int $userId, ?int $year = null, string $documentType = 'faktura', string $prefix = ''): string
    {
        $year = $year ?? now()->year;

        // Set default prefixes for different document types
        if (empty($prefix)) {
            $prefix = match ($documentType) {
                'avansna_faktura' => 'A',
                'profaktura' => 'P',
                'knjizno_odobrenje' => 'KO',
                'faktura' => '',
                default => ''
            };
        }

        // Create the pattern to match existing numbers for this document type and prefix
        $pattern = $prefix ? '^'.preg_quote($prefix).'([0-9]+)/'.$year.'$' : '^[0-9]+/'.$year.'$';

        // Find the highest number for this document type, prefix, year and user
        $highestNumber = static::where('user_id', $userId)
            ->whereYear('issue_date', $year)
            ->where('invoice_document_type', $documentType)
            ->where('invoice_number', 'REGEXP', $pattern)
            ->get()
            ->map(function ($invoice) use ($prefix) {
                $number = $invoice->invoice_number;
                if ($prefix) {
                    // Extract number from "A1/2025" -> 1
                    $parts = explode('/', $number);

                    return (int) substr($parts[0], strlen($prefix));
                } else {
                    // Extract number from "25/2025" -> 25
                    return (int) explode('/', $number)[0];
                }
            })
            ->max() ?? 0;

        return $prefix.($highestNumber + 1).'/'.$year;
    }

    public function updateAmount(): void
    {
        // Don't auto-update amount for storno invoices as they have manually set negative amounts
        if ($this->is_storno) {
            return;
        }

        $totalAmount = $this->items()->sum('amount');
        $this->updateQuietly(['amount' => $totalAmount]);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = static::generateInvoiceNumber(
                    $invoice->user_id,
                    $invoice->issue_date ? $invoice->issue_date->year : now()->year,
                    $invoice->invoice_document_type ?? 'faktura'
                );
            }
        });

        static::saved(function ($invoice) {
            $invoice->updateAmount();
        });

        static::deleting(function ($invoice) {
            // If this is a storno invoice being deleted, restore the original invoice
            if ($invoice->is_storno && $invoice->original_invoice_id) {
                $originalInvoice = static::find($invoice->original_invoice_id);
                if ($originalInvoice) {
                    // Restore based on actual payment records
                    // If the original invoice has related income/payment records, it should be 'charged'
                    // Otherwise, restore to 'issued'
                    $hasPayments = $originalInvoice->incomes()->count() > 0;
                    $newStatus = $hasPayments ? 'charged' : 'issued';

                    $originalInvoice->update(['status' => $newStatus]);
                }
            }
        });
    }
}
