<?php

declare(strict_types=1);

return [
    'extraction_driver' => env('DOCUMENT_EXTRACTION_DRIVER'),
    'extraction_url' => env('DOCUMENT_EXTRACTION_URL'),
    'extraction_api_key' => env('DOCUMENT_EXTRACTION_API_KEY'),
    'timeout_seconds' => (int) env('DOCUMENT_EXTRACTION_TIMEOUT_SECONDS', 60),
    'retention_days' => (int) env('DOCUMENT_ANALYSIS_RETENTION_DAYS', 90),
    'allowed_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
];
