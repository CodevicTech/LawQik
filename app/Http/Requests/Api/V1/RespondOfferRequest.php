<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class RespondOfferRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['sometimes', 'in:accept,reject,wait'],
            'response_note' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
