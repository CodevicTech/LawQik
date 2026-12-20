<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLawyerProfileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['sometimes', 'string', 'max:150'],
            'public_phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'practice_courts' => ['sometimes', 'array', 'max:3'],
            'practice_courts.*' => ['required', 'distinct', 'in:supreme,high,district'],
            'bar_registration_number' => ['sometimes', 'nullable', 'string', 'max:80', Rule::unique('lawyer_profiles', 'bar_registration_number')->ignore($this->user()?->lawyerProfile?->id)],
            'bar_council' => ['sometimes', 'nullable', 'string', 'max:150'],
            'enrollment_year' => ['sometimes', 'nullable', 'integer', 'between:1950,'.date('Y')],
            'practice_state_id' => ['sometimes', 'nullable', 'exists:states,id'],
            'practice_city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'bio' => ['sometimes', 'nullable', 'string'],
            'consultation_modes' => ['sometimes', 'array', 'min:1', 'max:3'],
            'consultation_modes.*' => ['required', 'distinct', 'in:chat,voice,video'],
            'accepts_instant' => ['sometimes', 'boolean'],
            'expertise' => ['sometimes', 'array'],
            'expertise.*.subcategory_id' => ['required_with:expertise', 'exists:expertise_subcategories,id'],
            'expertise.*.proficiency_level' => ['sometimes', 'in:basic,intermediate,advanced,expert'],
            'expertise.*.experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'expertise.*.is_primary' => ['sometimes', 'boolean'],
            'languages' => ['sometimes', 'array'],
            'languages.*' => ['exists:languages,code'],
            'service_areas' => ['sometimes', 'array'],
            'service_areas.*.state_id' => ['required_with:service_areas', 'exists:states,id'],
            'service_areas.*.district_id' => ['sometimes', 'nullable', 'exists:districts,id'],
            'service_areas.*.city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'service_areas.*.is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
