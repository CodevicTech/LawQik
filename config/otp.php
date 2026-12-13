<?php

declare(strict_types=1);

return [
    'length' => 6,
    'ttl_seconds' => 300,
    'max_attempts' => 5,
    'resend_seconds' => 60,
    'default_channel' => env('OTP_DEFAULT_CHANNEL', 'sms'),
    'expose_in_response' => env('OTP_EXPOSE_IN_RESPONSE', false),
    'channels' => [
        'sms' => [
            'driver' => env('OTP_SMS_DRIVER', 'log'),
        ],
        'email' => [
            'driver' => env('OTP_EMAIL_DRIVER', 'log'),
        ],
    ],
];
