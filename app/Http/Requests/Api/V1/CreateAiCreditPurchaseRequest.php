<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateAiCreditPurchaseRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('package_code')) {
            $this->merge(['package_code' => mb_strtoupper(trim((string) $this->input('package_code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'package_code' => ['required', 'string', 'max:40', 'exists:ai_credit_packages,code'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
