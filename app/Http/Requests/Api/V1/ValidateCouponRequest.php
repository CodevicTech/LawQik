<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Services\CouponService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidateCouponRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
            'service' => ['sometimes', 'string', Rule::in(CouponService::SERVICES)],
            'amount_minor' => ['required_without_all:consultation_id,service_order_id', 'integer', 'min:1'],
            'consultation_id' => ['sometimes', 'integer', 'exists:consultations,id'],
            'service_order_id' => ['sometimes', 'string', 'exists:service_orders,public_id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:expertise_categories,id'],
            'quantity' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
