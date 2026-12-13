<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateDocumentAnalysisOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'attachment_public_id' => ['required', 'string', 'exists:attachments,public_id'],
            'language' => ['sometimes', 'string', 'in:en,hi'],
            'lawyer_review_requested' => ['sometimes', 'boolean'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
