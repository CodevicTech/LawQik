<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreAvailabilityRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'slots' => ['present', 'array', 'max:42'],
            'slots.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'slots.*.start_time' => ['required', 'date_format:H:i'],
            'slots.*.end_time' => ['required', 'date_format:H:i', 'different:slots.*.start_time'],
            'slots.*.timezone' => ['sometimes', 'timezone:all', 'max:64'],
            'slots.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
