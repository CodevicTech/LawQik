<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'consultation_type_code' => ['required', 'exists:consultation_types,code'],
            'subcategory_id' => ['required', 'exists:expertise_subcategories,id'],
            'lawyer_profile_id' => ['sometimes', 'integer', 'exists:lawyer_profiles,id'],
            'duration_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
            'instant' => ['sometimes', 'boolean'],
        ];
    }
}
