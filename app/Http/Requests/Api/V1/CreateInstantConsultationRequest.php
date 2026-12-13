<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateInstantConsultationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'consultation_type_code' => ['required', 'exists:consultation_types,code'],
            'subcategory_id' => ['required', 'exists:expertise_subcategories,id'],
            'state_id' => ['sometimes', 'nullable', 'exists:states,id'],
            'city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'duration_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
            'preferred_lawyer_profile_id' => ['sometimes', 'nullable', 'exists:lawyer_profiles,id'],
        ];
    }
}
