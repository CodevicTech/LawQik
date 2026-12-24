<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    private const WEBHOOK_SECRET = 'whsec_test_secret';

    private const ORDER_ID = 'order_webhook_001';

    private const PAYMENT_ID = 'pay_webhook_001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config([
            'payment.default_gateway' => 'razorpay',
            'payment.gateways.razorpay.key_id' => 'rzp_test_public_key',
            'payment.gateways.razorpay.key_secret' => 'rzp_test_private_secret',
            'payment.gateways.razorpay.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    public function test_signed_webhook_is_processed_once_and_replay_is_safe(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.captured');

        $this->postWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.queued', true);

        $event = WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertTrue($event->signature_valid);
        $this->assertSame('processed', $event->status);
        $this->assertSame(1, (int) $event->attempts);
        $this->assertSame('payment.captured', $event->event_type);
        $this->assertSame('captured', $payment->fresh()->status);
        // Payment dispatches the selected lawyer's offer. Only the lawyer can accept it.
        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $this->assertSame(1, $consultation->offers()->where('status', 'offered')->count());
        $this->assertDatabaseCount('ledger_entries', 4);

        $this->postWebhook($payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processed')
            ->assertJsonPath('data.queued', false);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertSame(1, (int) $event->fresh()->attempts);
        $this->assertDatabaseCount('ledger_entries', 4);
    }

    public function test_invalid_signature_is_rejected_and_recorded_for_alerting(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.captured');

        $this->postWebhook($payload, 'deadbeef')
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $event = WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertFalse($event->signature_valid);
        $this->assertSame('invalid', $event->status);
        $this->assertSame('Invalid webhook signature.', $event->error);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_stale_signed_webhook_is_rejected_before_any_payment_side_effects(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.captured', 'captured', null, now()->subMinutes(10)->timestamp);

        $this->postWebhook($payload)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_TIMESTAMP_STALE');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_webhook_reusing_order_id_as_payment_id_does_not_fail_the_job(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.captured', 'captured', self::ORDER_ID);

        $this->postWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'received');

        $event = WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertSame('processed', $event->status);
        $this->assertNull($event->error);
        $this->assertSame('captured', $payment->fresh()->status);
        // Payment dispatches the selected lawyer's offer. Only the lawyer can accept it.
        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $this->assertSame(1, $consultation->offers()->where('status', 'offered')->count());
        $this->assertDatabaseCount('ledger_entries', 4);
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertDatabaseHas('payment_transactions', [
            'payment_id' => $payment->id,
            'provider_transaction_id' => self::ORDER_ID,
            'type' => 'authorization',
            'status' => 'pending',
        ]);
    }

    public function test_signed_payment_failed_webhook_marks_payment_failed(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.failed', 'failed');

        $this->postWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'received');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('processed', WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail()->status);
        $this->assertSame('cancelled', $consultation->fresh()->status);
        $this->assertSame('payment_failed', $consultation->fresh()->cancellation_reason);
    }

    public function test_order_paid_webhook_is_mapped_to_capture(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('order.paid');

        $this->postWebhook($payload)->assertAccepted();

        $event = WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertSame('payment.captured', $event->event_type);
        $this->assertSame('payment.captured', $event->payload['event_type']);
        $this->assertSame('captured', $payment->fresh()->status);
    }

    public function test_unknown_webhook_event_is_rejected_explicitly(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $this->createRazorpayPayment($customer, $consultation);
        $payload = $this->payload('payment.unknown');

        $this->postWebhook($payload)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_EVENT_UNSUPPORTED');

        $event = WebhookEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertTrue($event->signature_valid);
        $this->assertSame('unsupported', $event->status);
    }

    /**
     * @return array{0: User, 1: Consultation}
     */
    private function createAppointment(): array
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $response->json('data.public_id'))->firstOrFail();

        return [$customer, $consultation];
    }

    private function createRazorpayPayment(User $customer, Consultation $consultation): Payment
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => self::ORDER_ID,
                'amount' => (int) $consultation->total_minor,
                'currency' => $consultation->currency,
                'status' => 'created',
            ]),
        ]);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/orders'));

        return Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postWebhook(array $payload, ?string $signatureOverride = null): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = $signatureOverride ?? hash_hmac('sha256', $body, self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/v1/webhooks/payments/razorpay',
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'Content-Type' => 'application/json',
                'X-Razorpay-Signature' => $signature,
            ]),
            $body,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $eventType, string $paymentStatus = 'captured', ?string $paymentId = null, ?int $createdAt = null): array
    {
        return [
            'event_id' => 'evt_'.Str::lower(Str::ulid()),
            'event' => $eventType,
            'created_at' => $createdAt ?? now()->timestamp,
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $paymentId ?? self::PAYMENT_ID,
                        'order_id' => self::ORDER_ID,
                        'amount' => 125000,
                        'currency' => 'INR',
                        'status' => $paymentStatus,
                        'method' => 'upi',
                    ],
                ],
                'order' => [
                    'entity' => [
                        'id' => self::ORDER_ID,
                        'receipt' => 'consultation_webhook_001',
                    ],
                ],
            ],
        ];
    }
}
