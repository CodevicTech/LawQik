<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAssignmentSettingsRequest extends FormRequest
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
            'lawyer_response_timeout_seconds' => ['required', 'integer', 'min:5', 'max:600'],
            'customer_wait_timeout_seconds' => ['required', 'integer', 'min:5', 'max:600'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:50'],
            'priority' => ['required', 'integer', 'min:0', 'max:100'],
            'auto_reassign_enabled' => ['sometimes', 'boolean'],
            'refund_rules' => ['required', 'string', 'max:10000', 'json'],
            'manual_assignment_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
