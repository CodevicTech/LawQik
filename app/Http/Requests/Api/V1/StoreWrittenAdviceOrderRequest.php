<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreWrittenAdviceOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subcategory_id' => ['required', 'integer', 'exists:expertise_subcategories,id'],
            'subject' => ['required', 'string', 'max:200'],
            'question' => ['required', 'string', 'max:5000'],
            'language' => ['sometimes', 'string', 'in:en,hi'],
            'attachment_id' => ['sometimes', 'nullable', 'integer', 'exists:attachments,id'],
            'method' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }
}
