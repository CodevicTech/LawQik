<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentManager;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(private readonly PaymentManager $paymentManager) {}

    public function handle(string $provider, Request $request): JsonResponse
    {
        if (! $this->paymentManager->isSupported($provider)) {
            throw ApiException::notFound('Unsupported payment provider.');
        }

        $rawBody = $request->getContent();
        $parsed = $this->paymentManager->gateway($provider)->parseWebhook($request);
        $eventId = (string) ($parsed['event_id'] ?? '');

        if ($eventId === '') {
            throw ApiException::badRequest('Webhook event id is required.', 'WEBHOOK_EVENT_ID_REQUIRED');
        }

        $signatureValid = $this->paymentManager->gateway($provider)->validateSignature($request);
        if ($provider === 'cashfree') {
            if (! $signatureValid) {
                throw ApiException::badRequest('Invalid webhook signature.', 'WEBHOOK_SIGNATURE_INVALID');
            }
            if ($parsed['event_type'] === 'ignored') {
                return ApiResponse::success(['status' => 'ignored']);
            }
            $rawBody = '';
            if (empty($parsed['provider_order_id'])) {
                throw ApiException::badRequest('Missing Cashfree order.');
            }
        }
        $eventType = (string) ($parsed['event_type'] ?? 'unknown');
        $canonicalType = $this->canonicalEventType($eventType);
        $payload = $this->payload($parsed, $rawBody);
        $attributes = [
            'provider' => $provider,
            'event_id' => $eventId,
            'event_type' => $canonicalType ?? $eventType,
            'payload' => $payload,
            'signature_valid' => $signatureValid,
            'status' => 'received',
            'attempts' => 0,
            'received_at' => now(),
        ];

        if (! $signatureValid) {
            $this->record($attributes, 'invalid', 'Invalid webhook signature.');

            throw ApiException::badRequest('Invalid webhook signature.', 'WEBHOOK_SIGNATURE_INVALID');
        }

        if ($canonicalType === null) {
            $this->record($attributes, 'unsupported', 'Unsupported webhook event type.');

            throw ApiException::badRequest('Unsupported webhook event type.', 'WEBHOOK_EVENT_UNSUPPORTED');
        }

        $existing = WebhookEvent::query()
            ->where('provider', $provider)
            ->where('event_id', $eventId)
            ->first();

        if ($existing !== null && ! ($provider === 'cashfree' && $existing->status === 'failed')) {
            if ($existing->status === 'invalid') {
                throw ApiException::badRequest('Invalid webhook signature.', 'WEBHOOK_SIGNATURE_INVALID');
            }

            if ($existing->status === 'unsupported') {
                throw ApiException::badRequest('Unsupported webhook event type.', 'WEBHOOK_EVENT_UNSUPPORTED');
            }

            return ApiResponse::success([
                'event_id' => $existing->event_id,
                'status' => $existing->status,
                'queued' => false,
            ], 'Webhook already processed.');
        }

        dispatch(new ProcessPaymentWebhook($provider, $eventId, $canonicalType, $payload));

        return ApiResponse::success([
            'event_id' => $eventId,
            'status' => 'received',
            'queued' => true,
        ], 'Webhook accepted.', [], 202);
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array<string, mixed>
     */
    private function payload(array $parsed, string $rawBody): array
    {
        return array_merge($parsed, [
            'event_type' => (string) ($parsed['event_type'] ?? 'unknown'),
            'provider_order_id' => data_get($parsed, 'provider_order_id')
                ?? data_get($parsed, 'order_id')
                ?? data_get($parsed, 'data.order_id')
                ?? data_get($parsed, 'data.payload.payment.entity.order_id')
                ?? data_get($parsed, 'data.payload.order.entity.id')
                ?? data_get($parsed, 'data.payload.order.entity.receipt')
                ?? data_get($parsed, 'data.data.object.metadata.order_reference'),
            'provider_payment_id' => data_get($parsed, 'provider_payment_id')
                ?? data_get($parsed, 'data.payload.payment.entity.id')
                ?? data_get($parsed, 'data.data.object.id'),
            'provider_refund_id' => data_get($parsed, 'provider_refund_id'),
            'raw_body' => $rawBody,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $attributes, string $status, ?string $error = null): void
    {
        WebhookEvent::query()->firstOrCreate(
            ['provider' => $attributes['provider'], 'event_id' => $attributes['event_id']],
            array_merge($attributes, [
                'status' => $status,
                'error' => $error,
                'processed_at' => $status === 'received' ? null : now(),
            ]),
        );
    }

    private function canonicalEventType(string $eventType): ?string
    {
        $allowedEvents = config('payment.webhook.allowed_events', []);

        if (! is_array($allowedEvents) || ! isset($allowedEvents[$eventType]) || ! is_string($allowedEvents[$eventType])) {
            return null;
        }

        return $allowedEvents[$eventType];
    }
}
