<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebasePushService
{
    public function send(Notification $notification): void
    {
        if (! NotificationService::mobilePushEnabled()) {
            return;
        }
        if ($notification->event_type === 'consultation.message'
            && ! \App\Models\ConsultationMessage::query()->whereKey(data_get($notification->data, 'message_id'))
                ->where('is_read', false)->exists()) {
            return;
        }
        $devices = DeviceToken::query()->where('user_id', $notification->user_id)
            ->where('provider', 'fcm')->where('is_active', true)->get();

        if ($devices->isEmpty()) {
            throw new RuntimeException('No registered Firebase device for this user.');
        }

        $project = config('services.fcm.project');
        $json = (string) config('services.fcm.account');
        if (! $project || ! $json) {
            throw new RuntimeException('Firebase credentials are missing.');
        }

        $token = Cache::remember('fcm.access.'.hash('sha256', $json), 3000, fn () => $this->authorize($json));

        $data = ['notification_id' => (string) $notification->id, 'event' => $notification->event_type];
        $incoming = $notification->event_type === 'call.incoming';
        $offerTitle = null;
        if ($incoming) {
            $call = \App\Models\CallSession::query()->where('public_id', $notification->data['call'])
                ->where('status', 'ringing')->first();
            if (! $call || ($call->metadata['invited_at'] ?? 0) < now()->subSeconds(75)->timestamp) {
                return;
            }
            $data['call'] = $call->public_id;
        }
        if ($notification->event_type === 'offer.received' && data_get($notification->data, 'offer_id')) {
            $offer = \App\Models\ConsultationOffer::query()->find(data_get($notification->data, 'offer_id'));
            if (! $offer || $offer->status !== 'offered' || ! $offer->expires_at?->isFuture()) {
                return;
            }
            $data['offer_id'] = (string) data_get($notification->data, 'offer_id');
            $offerTitle = match (data_get($notification->data, 'consultation_type')) {
                'chat' => 'New chat request',
                'voice' => 'New audio consultation request',
                'video' => 'New video consultation request',
                default => 'New consultation request',
            };
        }
        if ($notification->event_type === 'consultation.accepted' && data_get($notification->data, 'consultation_id')) {
            $data['consultation_id'] = (string) data_get($notification->data, 'consultation_id');
        }

        $delivered = false;
        foreach ($devices as $device) {
            $result = Http::withToken($token)->timeout(10)->post(
                'https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send',
                ['message' => [
                    'token' => $device->token,
                    'notification' => ['title' => $incoming ? $notification->title : ($offerTitle ?? match ($notification->event_type) {
                        'verification.activated' => 'Your LawQik lawyer profile is active',
                        'payout.review' => 'Payout account review completed',
                        'consultation.message' => 'New private message',
                        'consultation.reminder' => 'Consultation reminder',
                        'consultation.accepted' => 'Consultation accepted',
                        'consultation.cancelled' => 'Consultation cancelled',
                        'consultation.reassigned' => 'Lawyer assignment updated',
                        default => 'LawQik update',
                    }),
                        'body' => $incoming ? 'Tap to answer in LawQik' : ($offerTitle ? 'Tap to review the request in LawQik.' : 'Open the app to view your notification.')],
                    ...($incoming ? ['android' => ['priority' => 'HIGH', 'ttl' => '15s',
                        'notification' => ['channel_id' => 'lawqik_calls', 'tag' => 'lawqik_call',
                            'visibility' => 'PRIVATE', 'default_vibrate_timings' => true]]] : []),
                    ...($offerTitle ? ['android' => ['priority' => 'HIGH', 'ttl' => '20s']] : []),
                    'data' => $data,
                ]],
            );
            if ($result->json('error.details.0.errorCode') === 'UNREGISTERED') {
                $device->update(['is_active' => false]);

                continue;
            }
            if (! $result->successful()) {
                throw new RuntimeException('Firebase rejected delivery (HTTP '.$result->status().').');
            }
            $delivered = true;
        }
        if (! $delivered) {
            throw new RuntimeException('No registered Firebase device accepted the notification.');
        }
    }

    private function authorize(string $json): string
    {
        $account = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $url = 'https://oauth2.googleapis.com/token';
        $now = time();
        $encode = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $encode(json_encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $url,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $payload = $header.'.'.$claims;
        if (! openssl_sign($payload, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Firebase signing failed.');
        }
        $response = Http::asForm()->timeout(10)->post($url, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $payload.'.'.$encode($signature),
        ]);
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException('Firebase authorization failed.');
        }

        return $response->json('access_token');
    }
}
