<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'consultation_id' => ['required', 'exists:consultations,id'],
            'method' => ['sometimes', 'string', 'max:50'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
