<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->route('customer')?->id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$userId],
            'phone_e164' => ['sometimes', 'nullable', 'string', 'max:20', 'unique:users,phone_e164,'.$userId],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'confirmed'],
            'preferred_language' => ['sometimes', 'string', 'size:2'],
            'timezone' => ['sometimes', 'string', 'max:100'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string'],
            'preferred_state_id' => ['sometimes', 'nullable', 'exists:states,id'],
            'preferred_city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
        ];
    }
}
