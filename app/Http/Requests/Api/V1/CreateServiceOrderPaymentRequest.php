<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateServiceOrderPaymentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
