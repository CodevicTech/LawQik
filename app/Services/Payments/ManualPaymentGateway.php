<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ManualPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'manual';
    }

    public function createOrder(string $orderReference, int $amountMinor, string $currency, array $metadata): array
    {
        return [
            'provider_order_id' => 'manual_'.$orderReference,
            'checkout' => [
                'type' => 'manual',
                'order_reference' => $orderReference,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
            ],
        ];
    }

    public function verify(array $data): array
    {
        return [
            'success' => true,
            'provider_payment_id' => $data['provider_payment_id'] ?? null,
            'status' => 'captured',
            'raw' => $data,
        ];
    }

    /**
     * @return array{provider_payment_id: string, status: string, raw: array<string, mixed>}
     */
    public function capture(string $providerPaymentId, int $amountMinor, string $currency, string $captureReference): array
    {
        return [
            'provider_payment_id' => $providerPaymentId,
            'status' => 'captured',
            'raw' => [
                'payment_id' => $providerPaymentId,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'capture_reference' => $captureReference,
                'mode' => 'manual_no_op',
            ],
        ];
    }

    public function refund(string $providerPaymentId, int $amountMinor, string $currency, string $refundReference): array
    {
        return [
            'provider_refund_id' => 'manual_refund_'.$refundReference,
            'status' => 'completed',
            'raw' => [
                'payment_id' => $providerPaymentId,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
            ],
        ];
    }

    public function validateSignature(Request $request): bool
    {
        return true;
    }

    public function parseWebhook(Request $request): array
    {
        $payload = $request->json()->all();

        return [
            'event_id' => (string) ($payload['id'] ?? (string) Str::ulid()),
            'event_type' => (string) ($payload['type'] ?? 'unknown'),
            'provider_payment_id' => data_get($payload, 'data.object.id'),
            'order_id' => data_get($payload, 'data.order_id'),
            'data' => $payload,
        ];
    }
}
