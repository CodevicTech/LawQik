<?php

declare(strict_types=1);

return [
    'provider' => env('WEBRTC_PROVIDER', 'webrtc'),
    'stun_urls' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('WEBRTC_STUN_URLS', 'stun:stun.l.google.com:19302'))),
        static fn (string $url): bool => $url !== '',
    )),
    'turn_url' => (string) env('WEBRTC_TURN_URL', ''),
    'turn_secret' => (string) env('WEBRTC_TURN_SECRET', ''),
    'credential_ttl_seconds' => (int) env('WEBRTC_CREDENTIAL_TTL_SECONDS', 300),
    'recording_enabled' => (bool) env('WEBRTC_RECORDING_ENABLED', false),
    'recording_requires_consent' => (bool) env('WEBRTC_RECORDING_REQUIRES_CONSENT', true),
];
