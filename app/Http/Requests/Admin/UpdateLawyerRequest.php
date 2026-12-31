<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\LawyerPhoto;
use App\Support\PracticeCourts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLawyerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expertise_present' => ['sometimes', 'boolean'],
            'expertise_ids' => ['sometimes', 'array'],
            'expertise_ids.*' => ['integer', 'distinct', Rule::exists('expertise_subcategories', 'id')->where('is_active', true)],
            ...PracticeCourts::rules($this),
            'photo' => LawyerPhoto::RULES,
            'display_name' => ['required', 'string', 'max:150'],
            'bar_registration_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'bar_council' => ['sometimes', 'nullable', 'string', 'max:150'],
            'enrollment_year' => ['sometimes', 'nullable', 'integer', 'digits:4'],
            'experience_years' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'practice_city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'bio' => ['sometimes', 'nullable', 'string'],
            'accepts_instant' => ['sometimes', 'boolean'],
        ];
    }
}
