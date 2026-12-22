<?php

namespace App\Http\Requests;

use App\Models\Document;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FileRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route('area')) {
            'documents' => ['file' => 'required|file|mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx|max:10240', 'name' => 'required|string|max:255', 'description' => 'nullable|string|max:4000', 'document_type' => ['required', Rule::in(array_keys(Document::getDocumentTypes()))]],
            'tax-obligations' => ['file' => 'required|file|mimes:pdf|max:10240', 'year' => 'required|integer|between:2000,2100', 'type' => 'required|in:pio,porez'],
            'kpo-books' => ['file' => 'required|file|mimes:pdf|max:10240']
        };
    }
}
