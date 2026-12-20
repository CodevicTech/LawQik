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
        if ($this->is('*/consultations/private-chat')) {
            return [
                'consultation_type_code' => ['required', 'in:chat'],
                'duration_minutes' => ['required', 'integer', 'in:15'],
                'subcategory_id' => ['required', 'integer', 'exists:expertise_subcategories,id'],
                'preferred_lawyer_profile_id' => ['sometimes', 'integer', 'exists:lawyer_profiles,id'],
                'private_chat_total_minor' => ['required', 'integer', 'min:1'],
                'notes' => ['required', 'string', 'max:8000'],
            ];
        }

        return [
            'consultation_type_code' => ['required', 'exists:consultation_types,code'],
            'subcategory_id' => ['required', 'exists:expertise_subcategories,id'],
            'state_id' => ['sometimes', 'nullable', 'exists:states,id'],
            'city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:8000'],
            'duration_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
            'document_pages' => ['required_with:document_type', 'integer', 'min:1', 'max:100000'],
            'document_type' => ['required_with:document_pages', 'string', 'max:120'],
            'custom_service' => ['sometimes', 'required', 'ulid', 'prohibits:document_pages,document_type,preferred_lawyer_profile_id'],
            'service_form_revision' => ['required_with:custom_service', 'string', 'size:64'],
            'service_answers' => ['sometimes', 'array', 'max:25'],
            'service_answers.*' => ['nullable', 'string', 'max:2000'],
            'free_chat' => ['sometimes', 'boolean', 'prohibits:document_pages,document_type,custom_service,preferred_lawyer_profile_id'],
            'preferred_lawyer_profile_id' => ['sometimes', 'nullable', 'exists:lawyer_profiles,id'],
        ];
    }
}
