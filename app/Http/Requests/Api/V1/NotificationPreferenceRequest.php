<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class NotificationPreferenceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array'],
            'preferences.*.event_type' => ['required', 'string', 'max:100'],
            'preferences.*.channel' => ['required', 'in:push,sms,email,in_app'],
            'preferences.*.is_enabled' => ['required', 'boolean'],
        ];
    }
}
