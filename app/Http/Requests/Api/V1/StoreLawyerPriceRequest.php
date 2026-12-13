<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreLawyerPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'consultation_type_code' => ['required', 'string', 'exists:consultation_types,code'],
            'duration_minutes' => ['required', 'integer', 'in:15,30,45'],
            'requested_amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
