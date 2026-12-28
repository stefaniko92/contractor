<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $total = DB::table('invoice_items')
            ->selectRaw('SUM(amount)')
            ->whereColumn('invoice_items.invoice_id', 'invoices.id');

        DB::table('invoices')
            ->where('amount', 0)
            ->where('is_storno', false)
            ->whereIn('invoice_document_type', ['faktura', 'profaktura', 'avansna_faktura'])
            ->where($total, '>', 0)
            ->update(['amount' => $total]);
    }

    // Rolling back the code must not zero out corrected financial records.
    public function down(): void {}
};
