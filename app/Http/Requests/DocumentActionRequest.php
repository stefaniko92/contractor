<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DocumentActionRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route('action')) {
            'send_to_efaktura' => ['due_date' => 'sometimes|required|date_format:Y-m-d'],
            'advance' => ['amount' => 'required|numeric|gt:0|decimal:0,2'],
            'final' => ['advances' => 'required|array|min:1', 'advances.*' => 'integer|distinct'],
            'create_credit_note' => ['amount' => 'required|numeric|gt:0|decimal:0,2', 'reason' => 'required|string|max:1000'],
            default => []
        };
    }
}
