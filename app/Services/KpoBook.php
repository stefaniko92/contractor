<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class KpoBook
{
    public static function documents(User $user): Builder
    {
        return Invoice::query()->where('user_id', $user->id)
            ->whereNotNull('issue_date')->where('status', '!=', 'in_preparation')
            ->whereIn('invoice_document_type', ['faktura', 'avansna_faktura', 'knjizno_odobrenje']);
    }

    public static function totals(Collection $documents): Collection
    {
        return $documents->groupBy('currency')->map(fn ($rows) => $rows->sum(
            fn (Invoice $invoice) => (int) round(self::signed($invoice, $invoice->amount) * 100)
        ) / 100)->sortKeys();
    }

    // Older KPO imports stored the absolute value along with the storno flag.
    public static function signed(Invoice $invoice, float $amount): float
    {
        return $invoice->is_storno && $invoice->amount > 0 ? -$amount : $amount;
    }
}
