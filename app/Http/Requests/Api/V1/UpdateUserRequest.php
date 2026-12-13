<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->user()?->id),
            ],
            'phone_e164' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('users', 'phone_e164')->ignore($this->user()?->id),
            ],
            'preferred_language' => ['sometimes', Rule::exists('languages', 'code')],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'avatar_attachment_id' => ['prohibited'],
        ];
    }
}
