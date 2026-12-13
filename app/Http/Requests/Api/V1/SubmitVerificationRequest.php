<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SubmitVerificationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'min:1'],
            'documents.*.attachment_id' => ['required', 'exists:attachments,id'],
            'documents.*.document_type' => ['required', 'in:identity_proof,bar_certificate,education_certificate,address_proof,profile_photo,other'],
            'documents.*.document_number' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
