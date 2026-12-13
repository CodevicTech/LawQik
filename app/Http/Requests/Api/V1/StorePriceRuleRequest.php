<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePriceRuleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope_type' => ['required', 'in:global,category,subcategory,lawyer'],
            'scope_id' => ['sometimes', 'nullable', 'integer'],
            'consultation_type_id' => ['required', 'exists:consultation_types,id'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['sometimes', 'size:3'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
