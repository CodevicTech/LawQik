<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lawyer_profile_id' => ['required', 'exists:lawyer_profiles,id'],
            'consultation_type_code' => ['required', 'exists:consultation_types,code'],
            'subcategory_id' => ['required', 'exists:expertise_subcategories,id'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
            'document_pages' => ['required_with:document_type', 'integer', 'min:1', 'max:100000'],
            'document_type' => ['required_with:document_pages', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
