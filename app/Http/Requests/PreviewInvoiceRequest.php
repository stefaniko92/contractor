<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PreviewInvoiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_id' => 'nullable|integer',
            'bank_account_id' => 'nullable|integer',
            'invoice_document_type' => 'sometimes|required|in:faktura,profaktura,avansna_faktura', 'invoice_number' => 'nullable|string',
            'invoice_type' => 'nullable|in:domestic,foreign',
            'currency' => 'nullable|string|size:3',
            'issue_date' => 'nullable|date',
            'delivery_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'trading_place' => 'nullable|string',
            'invoice_items' => 'nullable|array',
            'invoice_items.*' => 'array',
            'invoice_items.*.description' => 'nullable|string',
            'invoice_items.*.unit' => 'nullable|string',
            'invoice_items.*.quantity' => 'nullable|numeric',
            'invoice_items.*.unit_price' => 'nullable|numeric',
            'invoice_items.*.discount_type' => 'nullable|in:percent,fixed',
            'invoice_items.*.discount_value' => 'nullable|numeric',
        ];
    }
}
