<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendOtpRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'destination' => [
                'required',
                'string',
                'max:200',
                function (string $attribute, mixed $value, callable $fail): void {
                    $channel = $this->input('channel');

                    if ($channel === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $fail('The destination must be a valid email address.');
                    }

                    if ($channel === 'sms' && ! preg_match('/^\+[1-9]\d{7,14}$/', (string) $value)) {
                        $fail('The destination must be a valid E.164 phone number.');
                    }
                },
            ],
            'channel' => ['required', 'in:sms,email'],
            'purpose' => ['sometimes', 'string', 'max:40'],
        ];
    }
}
