<?php

namespace App\Http\Requests;

use App\Services\CreateInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreVueInvoiceRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->user();

        return [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->where('user_id', $user->id)],
            'bank_account_id' => ['nullable', 'integer', Rule::exists('bank_accounts', 'id')->where('user_company_id', $user->userCompany?->id ?? -1)->where('currency', is_string($this->currency) ? $this->currency : '')],
            'revision' => $this->route('id') ? 'required|string|size:64' : 'nullable',
            'invoice_document_type' => 'sometimes|required|in:faktura,profaktura,avansna_faktura', 'invoice_number' => ['nullable', 'string', 'max:255', Rule::unique('invoices')->ignore((int) $this->route('id'))->where('user_id', $user->id)->where('invoice_document_type', $this->string('invoice_document_type', 'faktura')->toString())],
            'issue_date' => 'required|date_format:Y-m-d',
            'delivery_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:issue_date',
            'trading_place' => 'required|string|max:255',
            'description' => 'nullable|string|max:10000',
            'order_reference' => 'nullable|string|max:255',
            'contract_reference' => 'nullable|string|max:255',
            'lot_reference' => 'nullable|string|max:255',
            'currency' => 'required|in:RSD,EUR,USD,GBP,CHF',
            'status' => 'required|in:issued,in_preparation',
            'invoice_items' => 'required|array|min:1|max:500',
            'invoice_items.*' => 'required|array',
            'invoice_items.*.description' => 'required|string|max:10000',
            'invoice_items.*.type' => 'required|in:product,service',
            'invoice_items.*.unit' => 'required|in:kom,sat,m,m2,m3,kg,l,pak,reč,dan',
            'invoice_items.*.quantity' => 'required|numeric|decimal:0,2|min:0.01|max:99999999.99',
            'invoice_items.*.unit_price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
            'invoice_items.*.discount_type' => 'required|in:fixed,percent',
            'invoice_items.*.discount_value' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $total = 0;
            foreach ($this->input('invoice_items') as $index => $line) {
                $max = $line['discount_type'] === 'percent' ? 100 : $line['unit_price'] * $line['quantity'];
                if ($line['discount_value'] > $max) {
                    $validator->errors()->add("invoice_items.$index.discount_value", __('Popust je veći od vrednosti stavke.'));
                }
                $total += CreateInvoice::lineTotal($line);
            }
            if ($total > 99999999.99) {
                $validator->errors()->add('invoice_items', __('Ukupan iznos je prevelik.'));
            }
        }];
    }
}
