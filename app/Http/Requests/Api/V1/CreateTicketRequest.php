<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateTicketRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:80'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'body' => ['required', 'string'],
            'dispute_id' => ['sometimes', 'nullable', 'exists:disputes,id'],
        ];
    }
}
