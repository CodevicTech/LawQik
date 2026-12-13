<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendWrittenAdviceMessageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required_without:attachment_id', 'nullable', 'string', 'max:5000'],
            'attachment_id' => ['required_without:body', 'nullable', 'integer', 'exists:attachments,id'],
        ];
    }
}
