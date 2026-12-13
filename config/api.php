<?php

declare(strict_types=1);

return [
    'version' => env('API_VERSION', 'v1'),
    'prefix' => 'api',
    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 100,
    ],
    'headers' => [
        'request_id' => 'X-Request-ID',
        'idempotency' => 'Idempotency-Key',
        'device_id' => 'X-Device-Id',
        'app_version' => 'X-App-Version',
    ],
];
