<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ProcessPaymentWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 30;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $eventId,
        public readonly string $eventType,
        public readonly array $payload,
    ) {}

    public function handle(PaymentService $paymentService): void
    {
        $lock = Cache::lock('payment-webhook:'.$this->provider.':'.$this->eventId, 60);

        if (! $lock->block(10)) {
            return;
        }

        try {
            if (WebhookEvent::query()
                ->where('provider', $this->provider)
                ->where('event_id', $this->eventId)
                ->when($this->provider === 'cashfree', fn ($q) => $q->where('status', '!=', 'failed'))
                ->exists()) {
                return;
            }

            $eventPayload = $this->payload;
            $eventPayload['event_type'] = $this->eventType;
            $event = $this->transientEvent($eventPayload);

            try {
                $paymentService->processWebhookEvent($event);
            } catch (Throwable $exception) {
                $this->record($event, 'failed', $exception->getMessage());

                throw $exception;
            }

            $this->record($event, (string) $event->status);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function transientEvent(array $payload): WebhookEvent
    {
        $event = new class(['provider' => $this->provider, 'event_id' => $this->eventId, 'event_type' => $this->eventType, 'payload' => $payload, 'signature_valid' => true, 'status' => 'received', 'attempts' => 0, 'received_at' => now()]) extends WebhookEvent
        {
            public function save(array $options = []): bool
            {
                return true;
            }
        };
        $event->exists = true;

        return $event;
    }

    private function record(WebhookEvent $event, string $status, ?string $error = null): void
    {
        if ($this->provider === 'cashfree') {
            WebhookEvent::where('provider', $this->provider)->where('event_id', $this->eventId)->where('status', 'failed')
                ->update(['status' => $status, 'error' => $error, 'processed_at' => now()]);
        }
        WebhookEvent::query()->firstOrCreate(
            ['provider' => $this->provider, 'event_id' => $this->eventId],
            [
                'event_type' => $this->eventType,
                'payload' => $event->payload,
                'signature_valid' => true,
                'status' => $status,
                'attempts' => (int) $event->attempts,
                'error' => $error,
                'received_at' => $event->received_at ?? now(),
                'processed_at' => now(),
            ],
        );
    }
}
