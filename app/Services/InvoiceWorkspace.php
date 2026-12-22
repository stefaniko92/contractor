<?php

namespace App\Services;

use App\Models\EfakturaInvoice;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class InvoiceWorkspace
{
    public function invoices(User $user): Builder
    {
        return $user->invoices()->where('invoice_document_type', 'faktura')->getQuery();
    }

    public function needsFirstInvoice(User $user): bool
    {
        return $this->invoices($user)->where('status', '!=', 'in_preparation')->doesntExist();
    }

    public function row(Invoice $invoice): array
    {
        $status = $invoice->balance_status ?? $invoice->status;

        return [
            ...$invoice->only(['id', 'invoice_document_type', 'invoice_number', 'currency', 'amount', 'is_storno']),
            'status' => $status, 'net_amount' => $invoice->net_amount ?? $invoice->amount,
            'client' => $invoice->client?->company_name,
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'late' => in_array($status, ['issued', 'sent', 'uncharged', 'unpaid'], true) && $invoice->due_date?->lt(today()),
        ];
    }

    public function revision(Invoice $invoice): string
    {
        return hash('sha256', serialize([$invoice->getAttributes(), $invoice->items->map->getAttributes()->all()]));
    }

    public function fields(Invoice $invoice, bool $copy): array
    {
        $fields = $invoice->only(['client_id', 'bank_account_id', 'currency', 'invoice_type', 'description', 'trading_place', 'order_reference', 'contract_reference', 'lot_reference']);
        if (! $copy) {
            $fields['invoice_number'] = $invoice->invoice_number;
            foreach (['issue_date', 'delivery_date', 'due_date'] as $field) {
                if ($invoice->$field) {
                    $fields[$field] = $invoice->$field->toDateString();
                }
            }
        }

        $fields['invoice_items'] = $invoice->items->map(fn (InvoiceItem $item) => [
            'description' => InvoiceItem::displayTitle($item->title, $item->description),
            'quantity' => $item->quantity,
            'unit_price' => $item->unit_price,
            'unit' => $item->unit ?: 'kom',
            'type' => $item->type ?: 'service',
            'discount_type' => $item->discount_type ?: 'percent',
            'discount_value' => $item->discount_value ?? 0,
        ])->values();

        return $fields;
    }

    public function canEdit(Invoice $invoice): bool
    {
        return $invoice->status === 'in_preparation' && ! $invoice->is_storno && ! $invoice->source_profaktura_id
            && ! $invoice->efakturaInvoice && ! $invoice->incomes()->exists() && ! $invoice->advanceApplications()->exists();
    }

    public function canCorrect(Invoice $invoice): bool
    {
        return in_array($invoice->invoice_document_type, ['faktura', 'avansna_faktura'])
            && in_array($invoice->status, ['issued', 'sent', 'uncharged', 'unpaid', 'charged', 'paid'])
            && ! $invoice->is_storno && ! $invoice->stornoInvoices()->exists()
            && ! $invoice->activeAdvanceApplications()->exists();
    }

    public function canPay(Invoice $invoice): bool
    {
        return in_array($invoice->invoice_document_type, ['faktura', 'avansna_faktura']) && in_array($invoice->status, ['issued', 'sent', 'uncharged', 'unpaid'], true)
            && ! $invoice->is_storno && $invoice->amount > 0 && ! $invoice->stornoInvoices()->exists()
            && $invoice->netCents() > 0;
    }

    public function details(Invoice $invoice): array
    {
        $payments = $invoice->incomes()->where('user_id', $invoice->user_id)->orderByDesc('date')->get();
        $sef = $invoice->efakturaInvoice?->status;
        $sent = in_array($sef, ['sent', 'delivered', 'accepted'], true);
        $reversed = $invoice->stornoInvoices()->exists();
        $issued = ! $invoice->is_storno && ! $reversed && ! in_array($invoice->status, ['in_preparation', 'storned', 'cancelled']);
        $normal = $issued && $invoice->invoice_document_type === 'faktura';
        $advance = $issued && $invoice->invoice_document_type === 'avansna_faktura';
        $credit = $issued && $invoice->invoice_document_type === 'knjizno_odobrenje';
        $locked = $invoice->activeAdvanceApplications()->exists();
        $net = $invoice->netCents();
        $paid = (int) round($payments->sum('amount') * 100);
        $editablePayments = $payments->isNotEmpty() && $this->canCorrect($invoice);

        $actions = [];
        $advances = [];
        if ($invoice->status === 'in_preparation' && $invoice->source_profaktura_id) {
            $actions['issue'] = __('Izdaj dokument');
        }
        if ($invoice->invoice_document_type === 'profaktura' && ! $invoice->is_storno && $invoice->status !== 'in_preparation') {
            $flow = app(InvoiceDocumentFlowService::class);
            if ($flow->remainingProformaAmount($invoice) > 0) {
                $actions['advance'] = __('Novi avans');
            }
            $advances = $invoice->advanceInvoices()->where('user_id', $invoice->user_id)->where('status', 'charged')->get()->filter(fn ($a) => $flow->availableAdvanceAmount($a) > 0)->map->only(['id', 'invoice_number', 'amount'])->values();
            if ($advances->isNotEmpty()) {
                $actions['final'] = __('Konačna faktura');
            }
        }

        if (($normal || $advance || $credit) && $invoice->client?->is_domestic && (! $sef || $sef === 'failed')) {
            $actions['send_to_efaktura'] = __('Pošalji na eFakturu');
        }
        if ($invoice->efakturaInvoice?->sef_invoice_id) {
            $actions['refresh_efaktura_status'] = __('Proveri SEF status');
        }
        if (($normal || $advance) && (! $sef || $sef === 'failed') && ! $locked && ! $invoice->creditNotes()->exists() && $payments->isEmpty() && ! in_array($invoice->status, ['charged', 'paid'])) {
            $actions['storno'] = __('Storniraj');
        }
        if ($normal && $sent && app(InvoiceDocumentFlowService::class)->availableCreditAmount($invoice) > 0) {
            $actions['create_credit_note'] = __('Knjižno odobrenje');
        }

        $row = $this->row($invoice);
        if ($reversed) {
            $row['status'] = 'storned';
        } elseif ($normal && $net <= $paid && $net < (int) round($invoice->amount * 100) && ! in_array($invoice->status, ['charged', 'paid'])) {
            $row['status'] = $paid ? 'charged' : 'credited';
        }
        $row['late'] = $row['late'] && $net > $paid && ! $reversed;

        return [
            ...$row,
            'net' => $net, 'editablePayments' => $editablePayments,
            'sefLabel' => EfakturaInvoice::statusLabel($sef), 'sefError' => $invoice->efakturaInvoice?->last_error,
            'sef' => $sef,
            'advances' => $advances, 'actions' => $actions,
            'description' => $invoice->description,
            'canPay' => $this->canPay($invoice) && $net > $paid,
            'paid' => $paid,
            'payments' => $payments->map(fn ($payment) => ['id' => $payment->id, 'date' => $payment->date->toDateString(), 'amount' => $payment->amount]),
        ];
    }
}
