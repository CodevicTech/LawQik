<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterCustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['sometimes', 'required', 'regex:/^[a-z][a-z0-9._]{2,29}$/', Rule::unique('users', 'username')],
            'email' => ['required_without:phone_e164', 'required_with:username', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone_e164' => ['required_without:email', 'required_with:username', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'phone_e164')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'preferred_language' => ['sometimes', 'size:2', 'exists:languages,code'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
