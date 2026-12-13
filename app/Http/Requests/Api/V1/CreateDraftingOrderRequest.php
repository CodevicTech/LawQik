<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Services\DraftingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateDraftingOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'draft_type' => ['required', 'string', Rule::in(DraftingService::DRAFT_TYPES)],
            'language' => ['sometimes', 'string', 'in:en,hi'],
            'inputs' => ['sometimes', 'array', 'max:40'],
            'inputs.*' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
