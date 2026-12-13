<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'size:'.config('otp.length', 6)],
            'purpose' => ['sometimes', 'string', 'max:40'],
        ];
    }
}
