<?php

declare(strict_types=1);

namespace App\Services;

class TurnCredentialService
{
    /**
     * @return array{
     *     ice_servers: array<int, array{urls: array<int, string>, username: string, credential: string}>,
     *     expires_at: string
     * }
     */
    public function credentials(int $userId): array
    {
        $secret = (string) config('webrtc.turn_secret', '');
        $username = '';
        $credential = '';
        $expiry = null;
        if ($secret !== '') {
            $ttlSeconds = max(1, (int) config('webrtc.credential_ttl_seconds', 300));
            $expiry = now()->addSeconds($ttlSeconds);
            $username = $expiry->getTimestamp().':'.$userId;
            $credential = base64_encode(hash_hmac('sha256', $username, $secret, true));
        }

        /** @var array<int, string> $stunUrls */
        $stunUrls = (array) config('webrtc.stun_urls', []);
        $urls = array_values(array_filter(
            $stunUrls,
            static fn (mixed $url): bool => is_string($url) && trim($url) !== '',
        ));
        $turnUrl = trim((string) config('webrtc.turn_url', ''));
        if ($secret !== '' && $turnUrl !== '') {
            $urls[] = $turnUrl;
        }

        return [
            'ice_servers' => [[
                'urls' => $urls,
                'username' => $username,
                'credential' => $credential,
            ]],
            'expires_at' => $expiry?->toIso8601String(),
            'degraded' => $secret === '',
        ];
    }
}
