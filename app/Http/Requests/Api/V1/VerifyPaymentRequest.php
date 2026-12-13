<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class VerifyPaymentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider_payment_id' => ['required', 'string', 'max:150'],
            'provider_order_id' => ['sometimes', 'string', 'max:150'],
            'signature' => ['sometimes', 'nullable', 'string', 'max:150'],
            'method' => ['sometimes', 'nullable', 'string', 'max:20', 'in:upi,card,netbanking'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'provider_payment_id' => 'razorpay_payment_id',
            'provider_order_id' => 'razorpay_order_id',
            'signature' => 'razorpay_signature',
        ];
        $merged = [];

        foreach ($aliases as $field => $alias) {
            if (! $this->filled($field) && $this->filled($alias)) {
                $merged[$field] = $this->input($alias);
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }
}
