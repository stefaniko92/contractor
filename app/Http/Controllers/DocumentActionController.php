<?php

namespace App\Http\Controllers;

use App\Http\Requests\DocumentActionRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\InvoiceDocumentFlowService;
use App\Services\InvoiceWorkspace;
use App\Services\SefInvoiceSubmissionService;
use App\Services\SefService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class DocumentActionController extends Controller
{
    public function __invoke(DocumentActionRequest $request, int $id, string $action, InvoiceWorkspace $workspace, InvoiceDocumentFlowService $flow)
    {
        $record = DB::transaction(function () use ($request, $id, $action, $workspace, $flow) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $invoice = $user->invoices()->lockForUpdate()->findOrFail($id);
            abort_unless(isset($workspace->details($invoice)['actions'][$action]), 403);
            switch ($action) {
                case 'issue':$invoice->updateQuietly(['status' => 'issued']);
                    break;
                case 'advance':return $flow->createAdvanceFromProforma($invoice, $request->float('amount'));
                case 'final':
                    if (! $user->canCreateInvoice()) {
                        throw ValidationException::withMessages(['limit' => __('Dostigli ste mesečni limit.')]);
                    }
                    $selected = $invoice->advanceInvoices()->where('user_id', $user->id)->whereIn('id', $request->advances)->lockForUpdate()->get();
                    abort_unless($selected->count() === count($request->advances), 403);

                    return $flow->createFinalInvoiceFromProforma($invoice, $selected);
                case 'create_credit_note':return $flow->createCreditNote($invoice, $request->float('amount'), $request->reason);
                case 'storno':return $this->storno($invoice);
                case 'refresh_efaktura_status':
                case 'send_to_efaktura':
                    if ($action === 'send_to_efaktura') {
                        if ($request->filled('due_date') && $invoice->invoice_document_type !== 'knjizno_odobrenje') {
                            if ($request->input('due_date') < $invoice->issue_date->toDateString()) {
                                throw ValidationException::withMessages(['due_date' => __('Dospeće ne može biti pre izdavanja.')]);
                            }
                            $invoice->due_date = $request->input('due_date');
                        }
                        $availability = SefService::forUser($user->id)->getAvailabilityStatus();
                        if (! $availability['available']) {
                            return $availability['message'];
                        }
                        if (! $invoice->client->allow_efaktura_bypass && (! $invoice->client->efaktura_verified || $invoice->client->efaktura_status !== 'active')) {
                            return __('Klijent nije verifikovan. Proveri klijenta na SEF-u.');
                        }
                    }
                    $result = $action === 'refresh_efaktura_status' ? $invoice->efakturaInvoice->refreshStatus() : app(SefInvoiceSubmissionService::class)->submit($invoice);
                    if ($action === 'send_to_efaktura' && ($result['success'] ?? false) && $invoice->isDirty('due_date')) {
                        $invoice->saveQuietly();
                    }
                    if (isset($result['error']) || ($result['success'] ?? true) === false) {
                        return $result['error'] ?? 'SEF zahtev nije uspeo.';
                    }
            }

            return $invoice;
        });
        if (is_string($record)) {
            return back()->withErrors(['sef_submission' => $record]);
        }
        if ($action === 'send_to_efaktura') {
            session()->flash('notice', 'eFaktura je poslata na SEF. Prihvatanje prati kroz status.');
        }

        return Inertia::location(route('vue.invoice.show', $record->id));
    }

    private function storno(Invoice $invoice): Invoice
    {
        $stornoInvoice = Invoice::create([
            'user_id' => $invoice->user_id,
            'client_id' => $invoice->client_id,
            'invoice_type' => $invoice->invoice_type,
            'invoice_document_type' => $invoice->invoice_document_type,
            'issue_date' => now(),
            'due_date' => now()->addDays(30),
            'trading_place' => $invoice->trading_place,
            'currency' => $invoice->currency,
            'description' => 'Storno fakture '.$invoice->invoice_number.' od '.$invoice->issue_date->format('d.m.Y'),
            'status' => 'storned',
            'amount' => -$invoice->amount,
            'is_storno' => true,
            'original_invoice_id' => $invoice->id,
            'original_invoice_number' => $invoice->invoice_number,
            'original_invoice_date' => $invoice->issue_date,
        ]);

        foreach ($invoice->items as $item) {
            InvoiceItem::create([
                'invoice_id' => $stornoInvoice->id,
                'title' => $item->title,
                'description' => 'Storno: '.$item->description,
                'type' => $item->type,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'unit_price' => -$item->unit_price,
                'discount_value' => $item->discount_value,
                'discount_type' => $item->discount_type,
                'amount' => -$item->amount,
                'currency' => $item->currency,
            ]);
        }

        $invoice->updateQuietly(['status' => 'storned']);

        return $stornoInvoice;
    }
}
