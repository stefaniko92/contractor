<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceClientRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tax_id' => ['required', 'string', 'max:50', Rule::unique('clients')->where('user_id', $this->user()->id)],
            'company_name' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'registration_number' => 'nullable|string|max:255',
            'vat_number' => 'nullable|string|max:255',
            'is_domestic' => 'required|boolean',
            'currency' => 'required|in:RSD,EUR,USD,GBP,CHF',
        ];
    }
}
