<?php

declare(strict_types=1);

return [
    'disk' => env('DOCUMENT_DISK', 'private'),
    'max_bytes' => (int) env('DOCUMENT_MAX_BYTES', 5242880),
    'allowed_mimes' => [
        'pdf',
        'jpg',
        'jpeg',
        'png',
        'webp',
    ],
    'signed_url_ttl_minutes' => (int) env('DOCUMENT_URL_TTL_MINUTES', 10),
];
