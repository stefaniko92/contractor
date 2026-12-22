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

    // Read-only projection. Credits reduce the original receivable, never the cash received.
    public function scopeWithBalances(Builder $query, int $userId): Builder
    {
        $ledger = static::query()->where('user_id', $userId)
            ->withSum(['incomes as receipts' => fn ($q) => $q->where('user_id', $userId)], 'amount')
            ->withSum(['creditNotes as adjustments' => fn ($q) => $q->where('user_id', $userId)->countsTowardsPausalIncome()], 'amount')
            ->withExists(['stornoInvoices as reversed' => fn ($q) => $q->where('user_id', $userId)]);

        $balances = static::query()->fromSub($ledger, 'ledger')->select('ledger.*')
            ->selectRaw('ROUND(amount + COALESCE(adjustments,0),2) as net_amount')
            ->selectRaw("CASE WHEN reversed OR is_storno OR status='storned' THEN 'storned'
                WHEN adjustments IS NOT NULL AND ROUND(amount + adjustments - COALESCE(receipts,0),2) <= 0
                    AND COALESCE(receipts,0)=0 AND status NOT IN ('charged','paid') THEN 'credited'
                WHEN adjustments IS NOT NULL AND ROUND(amount + adjustments - receipts,2) <= 0 THEN 'charged'
                ELSE status END as balance_status")
            ->selectRaw("COALESCE(receipts, CASE WHEN status IN ('charged','paid') THEN amount ELSE 0 END) as paid_amount");

        return $query->fromSub($balances, 'invoices');
    }

    public function scopeTotalsByCurrency(Builder $query, int $userId): Builder
    {
        return $query->where('invoices.user_id', $userId)->countsTowardsPausalIncome()->reorder()
            ->select('invoices.currency')
            ->selectRaw('SUM(invoices.net_amount) as billed')
            ->selectRaw('SUM(invoices.paid_amount) as collected')
            ->groupBy('invoices.currency');
    }

    public function netCents(): int
    {
        $adjustments = $this->creditNotes()->where('user_id', $this->user_id)->countsTowardsPausalIncome()->sum('amount');

        return (int) round($this->amount * 100) + (int) round($adjustments * 100);
    }

    public function scopeCountsTowardsPausalIncome(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoices as reversals')
            ->whereColumn('reversals.original_invoice_id', $query->qualifyColumn('id'))
            ->whereColumn('reversals.user_id', $query->qualifyColumn('user_id'))
            ->where('reversals.is_storno', true))->whereIn('status', [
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
        return $this->hasMany(Invoice::class, 'original_invoice_id')->where('is_storno', true);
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

    public function activeAdvanceApplications(): HasMany
    {
        return $this->advanceApplicationsAsAdvance()->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'storned')->whereDoesntHave('stornoInvoices'));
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
