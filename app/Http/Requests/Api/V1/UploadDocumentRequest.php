<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UploadDocumentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp',
                'max:'.(int) ceil(((int) config('document.max_bytes', 5242880)) / 1024),
            ],
            'purpose' => ['required', 'string', 'max:80'],
            'document_type' => ['sometimes', 'string', 'max:40'],
            'document_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'expires_on' => ['sometimes', 'nullable', 'date', 'after:issued_on'],
            'attachable_type' => ['sometimes', 'nullable', 'string', 'max:120'],
            'attachable_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
