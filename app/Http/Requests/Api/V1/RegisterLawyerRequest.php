<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Services\LawyerPhoto;
use App\Support\PracticeCourts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterLawyerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...PracticeCourts::rules($this),

            'name' => ['required', 'string', 'max:150'],
            'username' => ['sometimes', 'required', 'regex:/^[a-z][a-z0-9._]{2,29}$/', Rule::unique('users', 'username')],
            'photo' => LawyerPhoto::RULES,
            'display_name' => ['required', 'string', 'max:150'],
            'email' => ['required_without:phone_e164', 'required_with:username', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone_e164' => ['required_without:email', 'required_with:username', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'phone_e164')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'bar_registration_number' => ['sometimes', 'nullable', 'string', 'max:80', Rule::unique('lawyer_profiles', 'bar_registration_number')],
            'bar_council' => ['sometimes', 'nullable', 'string', 'max:150'],
            'enrollment_year' => ['sometimes', 'nullable', 'integer', 'between:1950,'.date('Y')],
            'experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'bio' => ['sometimes', 'nullable', 'string'],
            'preferred_language' => ['sometimes', 'size:2', 'exists:languages,code'],
            'timezone' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
