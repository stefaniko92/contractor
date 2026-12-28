<?php

namespace App\Services;

use App\Helpers\NbsQrCodeHelper;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Support\Collection;

final class InvoicePrint
{
    public readonly string $language;

    public readonly string $currency;

    public readonly ?BankAccount $account;

    public readonly Collection $lines;

    public readonly float $total;

    public readonly float $subtotal;

    public readonly float $discount;

    public function __construct(public readonly Invoice $invoice, ?string $language = null)
    {
        $company = $invoice->user->userCompany;
        $this->language = in_array($language, ['sr', 'en', 'both'], true)
            ? $language : ($company?->pdf_language ?: ($invoice->client->is_domestic ? 'sr' : 'en'));
        $this->currency = $invoice->currency ?: 'RSD';
        $account = $invoice->bankAccount;
        if (! $account && ! $invoice->bank_account_id && $company) {
            $account = $company->bankAccounts()->where('currency', $this->currency)->where('is_primary', true)->first();
        }
        $this->account = $account && $company && $account->user_company_id == $company->id && $account->currency === $this->currency ? $account : null;
        $this->lines = $invoice->items->map(function (InvoiceItem $item) {
            $gross = $item->quantity * $item->unit_price;
            $value = (float) $item->discount_value;
            $fixed = $item->discount_type === 'fixed';
            $discount = $fixed ? $value : $gross * $value / 100;
            $amount = $item->amount ?? max(0, round($gross - $discount, 2));

            return (object) [
                'item' => $item,
                'title' => InvoiceItem::displayTitle($item->title, $item->description),
                'gross' => round($gross, 2),
                'amount' => (float) $amount,
                'discount' => $value ? number_format($value, 2).($fixed ? ' '.$this->currency : '%') : '—',
            ];
        });
        $this->subtotal = round($this->lines->sum('gross'), 2);
        $this->total = $this->lines->isEmpty() ? (float) $invoice->amount : round($this->lines->sum('amount'), 2);
        $this->discount = round($this->subtotal - $this->total, 2);
    }

    public function label(string $key, array $args = []): string
    {
        $en = __('invoice_pdf.'.$key, $args, 'en');
        $sr = __('invoice_pdf.'.$key, $args, 'sr');

        return match ($this->language) {
            'en' => $en,
            'both' => $en === $sr ? $en : $en.($key === 'tax_notice.message' ? '<br>' : ' / ').$sr,
            default => $sr,
        };
    }

    public function unit(?string $unit): string
    {
        $units = match (mb_strtolower(rtrim(trim($unit ?? ''), '.'))) {
            'kom', 'komad', 'pcs', 'piece' => ['kom', 'pcs'],
            'sat', 'h', 'hour' => ['sat', 'hour'],
            'mesec', 'mjesec', 'month' => ['mesec', 'month'],
            'dan', 'day' => ['dan', 'day'],
            'usluga', 'service' => ['usluga', 'service'],
            'pak', 'paket', 'pack' => ['pak', 'pack'],
            'reč', 'rec', 'word' => ['reč', 'word'],
            'godina', 'year' => ['godina', 'year'],
            default => null,
        };

        return $units ? match ($this->language) {
            'en' => $units[1], 'both' => $units[1].' / '.$units[0], default => $units[0],
        } : (string) $unit;
    }

    public function canShowQr(): bool
    {
        return $this->currency === 'RSD' && $this->invoice->client->is_domestic
            && $this->account?->account_type === 'domestic' && filled($this->account->account_number)
            && $this->total > 0 && ! $this->invoice->is_storno
            && $this->invoice->invoice_document_type !== 'knjizno_odobrenje';
    }

    public function qr(string $companyName): ?string
    {
        if (! $this->canShowQr()) {
            return null;
        }
        try {
            return NbsQrCodeHelper::generateQrCodeBase64([
                'recipient_account' => $this->account->account_number,
                'recipient_name' => $companyName,
                'amount' => $this->total,
                'payer_name' => $this->invoice->client->company_name,
                'payment_code' => '289',
                'purpose' => '',
                'model' => '97',
                'reference_number' => $this->invoice->invoice_number,
            ], 120);
        } catch (\Exception $e) {
            report($e);

            return null;
        }
    }
}
