<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePayoutAccountRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:bank,upi,wallet'],
            'holder_name' => ['required', 'string', 'max:150'],
            'bank_name' => ['required_if:type,bank', 'nullable', 'string', 'max:150'],
            'account_number' => ['required_if:type,bank', 'nullable', 'string', 'max:80'],
            'ifsc' => ['required_if:type,bank', 'nullable', 'string', 'max:20'],
            'upi_id' => ['required_if:type,upi', 'nullable', 'string', 'max:120'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
