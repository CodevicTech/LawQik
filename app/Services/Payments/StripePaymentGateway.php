<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class StripePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'stripe';
    }

    public function createOrder(string $orderReference, int $amountMinor, string $currency, array $metadata): array
    {
        $response = $this->http()->post('/payment_intents', [
            'amount' => $amountMinor,
            'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => array_merge(['order_reference' => $orderReference], $metadata),
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the order.', 'PAYMENT_PROVIDER_ERROR', $response->json());
        }

        $payload = $response->json();

        return [
            'provider_order_id' => (string) $payload['id'],
            'checkout' => [
                'type' => 'stripe_payment_intent',
                'client_secret' => $payload['client_secret'] ?? null,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
            ],
        ];
    }

    public function verify(array $data): array
    {
        $id = (string) ($data['provider_order_id'] ?? $data['provider_payment_id'] ?? '');
        $response = $this->http()->get('/payment_intents/'.rawurlencode($id));

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider verification failed.', 'PAYMENT_VERIFICATION_FAILED', $response->json());
        }

        $payload = $response->json();

        return [
            'success' => ($payload['status'] ?? null) === 'succeeded',
            'provider_payment_id' => $payload['id'] ?? null,
            'status' => $payload['status'] ?? 'unknown',
            'raw' => $payload,
        ];
    }

    /**
     * @return array{provider_payment_id: string, status: string, raw: array<string, mixed>}
     */
    public function capture(string $providerPaymentId, int $amountMinor, string $currency, string $captureReference): array
    {
        $response = $this->http()->post('/payment_intents/'.rawurlencode($providerPaymentId).'/capture', [
            'amount_to_capture' => $amountMinor,
            'metadata' => ['capture_reference' => $captureReference],
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the capture.', 'PAYMENT_CAPTURE_FAILED', $response->json());
        }

        $payload = $response->json();

        return [
            'provider_payment_id' => (string) ($payload['id'] ?? $providerPaymentId),
            'status' => ($payload['status'] ?? null) === 'succeeded' ? 'captured' : (string) ($payload['status'] ?? 'unknown'),
            'raw' => is_array($payload) ? $payload : [],
        ];
    }

    public function refund(string $providerPaymentId, int $amountMinor, string $currency, string $refundReference): array
    {
        $response = $this->http()->post('/refunds', [
            'payment_intent' => $providerPaymentId,
            'amount' => $amountMinor,
            'metadata' => ['refund_reference' => $refundReference],
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the refund.', 'REFUND_PROVIDER_ERROR', $response->json());
        }

        $payload = $response->json();

        return [
            'provider_refund_id' => (string) ($payload['id'] ?? ''),
            'status' => ($payload['status'] ?? null) === 'succeeded' ? 'completed' : 'processing',
            'raw' => $payload,
        ];
    }

    public function validateSignature(Request $request): bool
    {
        $secret = (string) config('payment.gateways.stripe.webhook_secret');

        if ($secret === '') {
            return false;
        }

        $header = (string) $request->header('Stripe-Signature', '');
        if (! preg_match('/t=(\d+)/', $header, $timeMatch) || ! preg_match('/v1=([a-f0-9]+)/', $header, $sigMatch)) {
            return false;
        }

        $timestamp = (int) $timeMatch[1];
        if (abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $sigMatch[1]);
    }

    public function parseWebhook(Request $request): array
    {
        $payload = $request->json()->all();

        return [
            'event_id' => (string) ($payload['id'] ?? ''),
            'event_type' => (string) ($payload['type'] ?? 'unknown'),
            'provider_payment_id' => data_get($payload, 'data.object.id'),
            'data' => $payload,
        ];
    }

    private function http(): PendingRequest
    {
        $key = (string) config('payment.gateways.stripe.key');

        if ($key === '') {
            throw ApiException::unavailable('Stripe is not configured.', 'PAYMENT_GATEWAY_NOT_CONFIGURED');
        }

        return Http::baseUrl((string) config('payment.gateways.stripe.base_url'))
            ->withToken($key)
            ->acceptJson()
            ->asJson();
    }
}
