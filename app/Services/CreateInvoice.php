<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateInvoice
{
    public static function lineTotal(array $item): float
    {
        $base = (float) $item['quantity'] * (float) $item['unit_price'];
        $discount = (float) ($item['discount_value'] ?? 0);

        return max(0, round($base - (($item['discount_type'] ?? 'percent') === 'fixed' ? $discount : $base * $discount / 100), 2));
    }

    public function handle(User $user, array $data, string $status, ?Invoice $draft = null): Invoice
    {
        return DB::transaction(function () use ($user, $data, $status, $draft): Invoice {
            $invoiceData = [
                'user_id' => $user->id,
                'client_id' => $data['client_id'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'invoice_type' => $data['invoice_type'],
                'invoice_document_type' => $data['invoice_document_type'] ?? 'faktura',
                'issue_date' => $data['issue_date'],
                'delivery_date' => $data['delivery_date'],
                'due_date' => $data['due_date'],
                'trading_place' => $data['trading_place'],
                'order_reference' => $data['order_reference'] ?? null,
                'contract_reference' => $data['contract_reference'] ?? null,
                'lot_reference' => $data['lot_reference'] ?? null,
                'currency' => $data['currency'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'amount' => 0, // Will be updated automatically after items are created
            ];

            // Add custom invoice number if provided
            if (! empty($data['invoice_number'])) {
                $invoiceData['invoice_number'] = $data['invoice_number'];
            }

            if ($draft) {
                abort_unless($draft->user_id === $user->id && $draft->status === 'in_preparation', 409);
                $draft->update($invoiceData);
                $draft->items()->delete();
                $invoice = $draft;
            } else {
                $invoice = Invoice::create($invoiceData);
            }

            // Create invoice items
            if (isset($data['invoice_items'])) {
                foreach ($data['invoice_items'] as $item) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'title' => mb_substr($item['description'], 0, 255),
                        'description' => $item['description'],
                        'type' => $item['type'],
                        'unit' => $item['unit'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'currency' => $data['currency'],
                        'discount_value' => $item['discount_value'] ?? 0,
                        'discount_type' => $item['discount_type'] ?? 'percent',
                        'amount' => self::lineTotal($item),
                    ]);
                }

                // Update invoice amount after all items are created
                $invoice->updateAmount();
            }

            return $invoice;
        });
    }
}
