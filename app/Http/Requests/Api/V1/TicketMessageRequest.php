<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class TicketMessageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string'],
            'attachment_id' => ['sometimes', 'nullable', 'exists:attachments,id'],
            'is_internal' => ['sometimes', 'boolean'],
        ];
    }
}
