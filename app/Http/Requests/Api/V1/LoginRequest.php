<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required_without:phone_e164', 'email'],
            'phone_e164' => ['required_without:email', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'string'],
            'expected_account_type' => ['sometimes', 'in:customer,lawyer,staff'],
        ];
    }
}
