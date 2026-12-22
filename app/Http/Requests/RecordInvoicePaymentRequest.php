<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecordInvoicePaymentRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->isMethod('delete')) {
            return ['paid' => 'required|integer|min:0'];
        }

        return [
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:99999999.99',
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'paid' => 'required|integer|min:0',
        ];
    }
}
