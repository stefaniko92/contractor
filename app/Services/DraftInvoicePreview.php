<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Support\Arr;

class DraftInvoicePreview
{
    /** Render the print template without persisting a draft or allocating a number. */
    public function render(User $user, array $fields): string
    {
        $user->loadMissing('userCompany');
        $client = ! empty($fields['client_id'])
            ? $user->clients()->findOrFail($fields['client_id'])
            : new Client(['company_name' => '—', 'is_domestic' => ($fields['invoice_type'] ?? 'domestic') === 'domestic']);
        $account = ! empty($fields['bank_account_id'])
            ? $user->userCompany?->bankAccounts()->findOrFail($fields['bank_account_id'])
            : null;

        $items = collect($fields['invoice_items'] ?? [])->map(function (array $item): InvoiceItem {
            $item = Arr::only($item, ['description', 'unit', 'discount_type', 'discount_value', 'quantity', 'unit_price']);
            $item['discount_type'] ??= 'percent';
            $item['title'] = $item['description'] ?? '';
            $item['discount_value'] = (float) ($item['discount_value'] ?? 0);
            $item['quantity'] = (float) ($item['quantity'] ?? 0);
            $item['unit_price'] = (float) ($item['unit_price'] ?? 0);

            return new InvoiceItem($item);
        });

        unset($fields['invoice_items']);
        $fields['invoice_number'] = filled($fields['invoice_number'] ?? null) ? $fields['invoice_number'] : '—';
        $invoice = (new Invoice($fields + ['invoice_document_type' => 'faktura']))
            ->setRelation('user', $user)
            ->setRelation('client', $client)
            ->setRelation('bankAccount', $account)
            ->setRelation('items', $items);

        $locale = app()->getLocale();
        try {
            return view('pdf.invoice', ['invoice' => $invoice, 'draftPreview' => true])->render();
        } finally {
            app()->setLocale($locale);
        }
    }
}
