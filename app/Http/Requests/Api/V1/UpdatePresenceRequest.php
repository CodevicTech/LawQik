<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePresenceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:online,busy,away,offline'],
            'max_concurrent' => ['sometimes', 'integer', 'between:1,10'],
            'auto_assign_enabled' => ['sometimes', 'boolean'],
            'socket_id' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
