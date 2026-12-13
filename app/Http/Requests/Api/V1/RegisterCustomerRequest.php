<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterCustomerRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required_without:phone_e164', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone_e164' => ['required_without:email', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'phone_e164')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'preferred_language' => ['sometimes', 'size:2', 'exists:languages,code'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
