<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\LawyerProfile;
use App\Models\LawyerWallet;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentSecurityHardeningTest extends TestCase
{
    private const RAZORPAY_SESSION_SECRET = 'rzp_hardening_secret_must_not_leak';

    private const RAZORPAY_SESSION_WEBHOOK_SECRET = 'whsec_razorpay_hardening_must_not_leak';

    private const STRIPE_SESSION_KEY = 'sk_hardening_secret_must_not_leak';

    private const STRIPE_WEBHOOK_SECRET = 'whsec_stripe_hardening_secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_over_refund_is_rejected_and_leaves_payment_ledger_and_wallet_unchanged(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($customer, $consultation, 'pay_hardening_over_refund_001');

        $ledgerCount = LedgerEntry::query()->count();
        $transactionCount = PaymentTransaction::query()->count();
        $walletBalances = $this->walletBalances((int) $consultation->lawyer_profile_id);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => (int) $payment->total_minor + 1,
                'reason' => 'Attempt to refund more than the captured amount.',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REFUND_EXCEEDS_PAID_AMOUNT');

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame($ledgerCount, LedgerEntry::query()->count());
        $this->assertSame($transactionCount, PaymentTransaction::query()->count());
        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame($walletBalances, $this->walletBalances((int) $consultation->lawyer_profile_id));
    }

    public function test_cumulative_over_refund_after_partial_refund_is_rejected(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($customer, $consultation, 'pay_hardening_partial_refund_001');

        $partialAmount = intdiv((int) $payment->total_minor, 2);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => $partialAmount,
                'reason' => 'First partial refund.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed');

        $ledgerCount = LedgerEntry::query()->count();
        $refundCount = Refund::query()->count();
        $walletBalances = $this->walletBalances((int) $consultation->lawyer_profile_id);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => (int) $payment->total_minor - $partialAmount + 1,
                'reason' => 'Second refund exceeding the remaining captured amount.',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REFUND_EXCEEDS_PAID_AMOUNT');

        $this->assertSame($refundCount, Refund::query()->count());
        $this->assertSame($ledgerCount, LedgerEntry::query()->count());
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertSame($walletBalances, $this->walletBalances((int) $consultation->lawyer_profile_id));
    }

    public function test_refund_of_terminal_consultation_does_not_resurrect_it_to_an_active_status(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($customer, $consultation, 'pay_hardening_terminal_refund_001');

        $consultation->update(['status' => 'completed']);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => (int) $payment->total_minor,
                'reason' => 'Refund after consultation was completed.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed');

        $terminalStatuses = ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'];
        $this->assertContains($consultation->fresh()->status, $terminalStatuses);
        $this->assertNotSame('accepted', $consultation->fresh()->status);
        $this->assertNotSame('in_progress', $consultation->fresh()->status);
        $this->assertNotSame('pending_payment', $consultation->fresh()->status);

        // A delayed capture webhook must not move the terminal consultation back to an active status.
        $this->postJson('/api/v1/webhooks/payments/manual', [
            'id' => 'evt_hardening_stale_capture_'.$payment->id,
            'type' => 'payment.captured',
            'data' => [
                'order_id' => $payment->provider_order_id,
                'object' => ['id' => 'pay_hardening_stale_capture_001'],
            ],
        ])->assertAccepted();

        $this->assertContains($consultation->fresh()->status, $terminalStatuses);
        $this->assertNotSame('accepted', $consultation->fresh()->status);
    }

    public function test_customer_cannot_view_verify_refund_or_read_invoice_for_another_customers_payment(): void
    {
        [$owner, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($owner, $consultation, 'pay_hardening_cross_user_001');
        $outsider = $this->userWithRoles(['customer']);

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->public_id)
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_hardening_forged_verify_001',
            ])
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => (int) $payment->total_minor,
                'reason' => 'Forged refund by another customer.',
            ])
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/invoice')
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 0);

        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_non_owner_lawyer_cannot_read_wallet_or_payout_account_and_cannot_delete_account(): void
    {
        $owner = $this->userWithRoles(['lawyer']);
        $ownerProfile = $this->lawyerProfile($owner);
        $this->app->make(LedgerService::class)->ensureWallet($ownerProfile->id, 'INR');
        DB::table('lawyer_wallets')
            ->where('lawyer_profile_id', $ownerProfile->id)
            ->update(['available_minor' => 987654]);

        $ownerAccountResponse = $this->actingAs($owner, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payout-accounts', [
                'type' => 'bank',
                'holder_name' => 'Owner Advocate',
                'bank_name' => 'State Bank',
                'account_number' => '999988887777',
                'ifsc' => 'SBIN0009999',
                'is_default' => true,
            ])
            ->assertCreated();

        $ownerAccountId = (int) $ownerAccountResponse->json('data.id');
        $this->assertDatabaseHas('payout_accounts', [
            'id' => $ownerAccountId,
            'lawyer_profile_id' => $ownerProfile->id,
        ]);

        $outsider = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($outsider);

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.available_minor', 0)
            ->assertJsonPath('data.lifetime_earned_minor', 0);

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/payout-accounts')
            ->assertOk()
            ->assertJsonMissing(['id' => $ownerAccountId])
            ->assertJsonMissing(['account_number_last4' => '7777']);

        $this->actingAs($outsider, 'sanctum')
            ->putJson('/api/v1/payout-accounts/'.$ownerAccountId, [
                'type' => 'bank',
                'holder_name' => 'Hijacked Holder',
                'bank_name' => 'State Bank',
                'ifsc' => 'SBIN0009999',
                'account_number' => '111122223333',
            ])
            ->assertForbidden();

        $this->actingAs($outsider, 'sanctum')
            ->deleteJson('/api/v1/payout-accounts/'.$ownerAccountId)
            ->assertForbidden();

        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/payout-accounts')
            ->assertForbidden();

        $this->actingAs($customer, 'sanctum')
            ->deleteJson('/api/v1/payout-accounts/'.$ownerAccountId)
            ->assertForbidden();

        $this->assertDatabaseHas('payout_accounts', [
            'id' => $ownerAccountId,
            'lawyer_profile_id' => $ownerProfile->id,
            'holder_name' => 'Owner Advocate',
        ]);
        $this->assertSame(987654, (int) LawyerWallet::query()->where('lawyer_profile_id', $ownerProfile->id)->firstOrFail()->available_minor);
    }

    public function test_sequential_duplicate_capture_attempts_produce_one_captured_payment_and_one_ledger_posting_set(): void
    {
        // PHPUnit executes sequentially; distinct idempotency keys emulate overlapping capture requests
        // so deduplication must come from the payment/ledger guards rather than the idempotency layer.
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createOrder($customer, $consultation);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->actingAs($customer, 'sanctum')
                ->withHeaders(['Idempotency-Key' => (string) Str::ulid()])
                ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                    'provider_payment_id' => 'pay_hardening_duplicate_capture_'.$attempt,
                ])
                ->assertOk()
                ->assertJsonPath('data.status', 'captured');
        }

        $this->assertSame(1, Payment::query()->where('consultation_id', $consultation->id)->count());
        $this->assertSame(2, PaymentTransaction::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, PaymentTransaction::query()->where('payment_id', $payment->id)->where('type', 'capture')->count());
        $this->assertSame(4, LedgerEntry::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, LedgerEntry::query()->where('payment_id', $payment->id)->distinct('transaction_id')->count('transaction_id'));
        $this->assertSame(1, Invoice::query()->where('consultation_id', $consultation->id)->count());
        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('accepted', $consultation->fresh()->status);
    }

    public function test_stripe_webhook_rejects_invalid_and_stale_signatures(): void
    {
        config([
            'payment.gateways.stripe.key' => self::STRIPE_SESSION_KEY,
            'payment.gateways.stripe.webhook_secret' => self::STRIPE_WEBHOOK_SECRET,
        ]);

        [, $consultation] = $this->createAppointment();
        $payment = $this->createProviderPayment($consultation, 'stripe', 'pi_hardening_signature_001');

        $this->postStripeWebhook(
            $this->stripePayload('evt_stripe_invalid_signature_001', 'pi_hardening_signature_001'),
            'deadbeef',
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $this->postStripeWebhook(
            $this->stripePayload('evt_stripe_stale_signature_001', 'pi_hardening_signature_001'),
            null,
            now()->subHour()->getTimestamp(),
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertSame(0, WebhookEvent::query()->where('signature_valid', true)->count());
        $this->assertSame(2, WebhookEvent::query()->where('status', 'invalid')->count());
    }

    public function test_stripe_webhook_replay_is_processed_once(): void
    {
        config([
            'payment.gateways.stripe.key' => self::STRIPE_SESSION_KEY,
            'payment.gateways.stripe.webhook_secret' => self::STRIPE_WEBHOOK_SECRET,
        ]);

        [, $consultation] = $this->createAppointment();
        $payment = $this->createProviderPayment($consultation, 'stripe', 'pi_hardening_replay_001');
        $payload = $this->stripePayload('evt_stripe_replay_001', 'pi_hardening_replay_001');

        $this->postStripeWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.queued', true);

        $event = WebhookEvent::query()->where('event_id', $payload['id'])->firstOrFail();
        $this->assertTrue($event->signature_valid);
        $this->assertSame('processed', $event->status);
        $this->assertSame(1, (int) $event->attempts);
        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame(4, LedgerEntry::query()->count());

        $this->postStripeWebhook($payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processed')
            ->assertJsonPath('data.queued', false);

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, (int) $event->fresh()->attempts);
        $this->assertSame(4, LedgerEntry::query()->count());
        $this->assertSame(1, PaymentTransaction::query()->where('payment_id', $payment->id)->where('type', 'capture')->count());
    }

    public function test_razorpay_webhook_signed_with_stale_secret_is_rejected(): void
    {
        config(['payment.gateways.razorpay.webhook_secret' => 'whsec_razorpay_rotated_secret']);

        [, $consultation] = $this->createAppointment();
        $payment = $this->createProviderPayment(
            $consultation,
            'razorpay',
            'order_hardening_stale_signature_001',
            'pay_hardening_stale_signature_001',
        );
        $payload = $this->razorpayPayload(
            'evt_razorpay_stale_signature_001',
            'order_hardening_stale_signature_001',
            'pay_hardening_stale_signature_001',
        );
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $staleSignature = hash_hmac('sha256', $body, 'whsec_razorpay_old_secret');

        $this->call(
            'POST',
            '/api/v1/webhooks/payments/razorpay',
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'Content-Type' => 'application/json',
                'X-Razorpay-Signature' => $staleSignature,
            ]),
            $body,
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => $payload['event_id'],
            'status' => 'invalid',
            'signature_valid' => false,
        ]);
    }

    public function test_webhook_signature_from_another_provider_is_rejected(): void
    {
        config([
            'payment.gateways.stripe.key' => self::STRIPE_SESSION_KEY,
            'payment.gateways.stripe.webhook_secret' => self::STRIPE_WEBHOOK_SECRET,
            'payment.gateways.razorpay.webhook_secret' => self::RAZORPAY_SESSION_WEBHOOK_SECRET,
        ]);

        [, $consultation] = $this->createAppointment();
        $payment = $this->createProviderPayment($consultation, 'stripe', 'pi_hardening_cross_provider_001');

        $stripePayload = $this->stripePayload('evt_hardening_stripe_to_razorpay_001', 'pi_hardening_cross_provider_001');
        $this->call(
            'POST',
            '/api/v1/webhooks/payments/razorpay',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(['Content-Type' => 'application/json']),
            json_encode($stripePayload, JSON_THROW_ON_ERROR),
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $razorpayPayload = $this->razorpayPayload(
            'evt_hardening_razorpay_to_stripe_001',
            'order_hardening_cross_provider_001',
            'pay_hardening_cross_provider_001',
        );
        $razorpayBody = json_encode($razorpayPayload, JSON_THROW_ON_ERROR);
        $this->call(
            'POST',
            '/api/v1/webhooks/payments/stripe',
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'Content-Type' => 'application/json',
                'X-Razorpay-Signature' => hash_hmac('sha256', $razorpayBody, self::RAZORPAY_SESSION_WEBHOOK_SECRET),
            ]),
            $razorpayBody,
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_payment_orders_response_does_not_expose_gateway_secrets(): void
    {
        config([
            'payment.default_gateway' => 'razorpay',
            'payment.gateways.razorpay.key_id' => 'rzp_hardening_public_key',
            'payment.gateways.razorpay.key_secret' => self::RAZORPAY_SESSION_SECRET,
            'payment.gateways.razorpay.webhook_secret' => self::RAZORPAY_SESSION_WEBHOOK_SECRET,
        ]);
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_hardening_secrets_001',
                'amount' => 125000,
                'currency' => 'INR',
                'status' => 'created',
            ]),
        ]);

        [$customer, $consultation] = $this->createAppointment();
        $razorpayResponse = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
                'method' => 'card',
            ])
            ->assertCreated();

        $razorpayBody = $razorpayResponse->getContent() ?: '';
        $this->assertStringNotContainsString(self::RAZORPAY_SESSION_SECRET, $razorpayBody);
        $this->assertStringNotContainsString(self::RAZORPAY_SESSION_WEBHOOK_SECRET, $razorpayBody);
        $this->assertStringNotContainsString('key_secret', $razorpayBody);
        $this->assertStringNotContainsString('api_secret', $razorpayBody);
        $this->assertStringNotContainsString('webhook_secret', $razorpayBody);
        $this->assertStringNotContainsString('signature_secret', $razorpayBody);
        $this->assertSame('rzp_hardening_public_key', $razorpayResponse->json('data.checkout.key_id'));

        $storedPayment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertStringNotContainsString(
            self::RAZORPAY_SESSION_SECRET,
            json_encode($storedPayment->metadata, JSON_THROW_ON_ERROR),
        );

        config([
            'payment.default_gateway' => 'stripe',
            'payment.gateways.stripe.key' => self::STRIPE_SESSION_KEY,
            'payment.gateways.stripe.webhook_secret' => 'whsec_stripe_hardening_must_not_leak',
        ]);
        Http::fake([
            'api.stripe.com/v1/payment_intents' => Http::response([
                'id' => 'pi_hardening_secrets_001',
                'client_secret' => 'pi_hardening_secrets_001_secret_client_public',
                'status' => 'requires_payment_method',
            ]),
        ]);

        [$stripeCustomer, $stripeConsultation] = $this->createAppointment();
        $stripeResponse = $this->actingAs($stripeCustomer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $stripeConsultation->id,
            ])
            ->assertCreated();

        $stripeBody = $stripeResponse->getContent() ?: '';
        $this->assertStringNotContainsString(self::STRIPE_SESSION_KEY, $stripeBody);
        $this->assertStringNotContainsString('whsec_stripe_hardening_must_not_leak', $stripeBody);
        $this->assertStringNotContainsString('key_secret', $stripeBody);
        $this->assertStringNotContainsString('api_secret', $stripeBody);
        $this->assertStringNotContainsString('webhook_secret', $stripeBody);
        $this->assertStringNotContainsString('signature_secret', $stripeBody);
        $this->assertSame(
            'pi_hardening_secrets_001_secret_client_public',
            $stripeResponse->json('data.checkout.client_secret'),
        );
    }

    /**
     * @return array{0: User, 1: Consultation, 2: LawyerProfile}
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

        return [$customer, $consultation, $profile];
    }

    private function createOrder(User $customer, Consultation $consultation): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        return Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
    }

    private function capturePayment(User $customer, Consultation $consultation, string $providerPaymentId): Payment
    {
        $payment = $this->createOrder($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => $providerPaymentId,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        return $payment->fresh();
    }

    private function createProviderPayment(
        Consultation $consultation,
        string $provider,
        string $providerOrderId,
        ?string $providerPaymentId = null,
    ): Payment {
        return Payment::query()->create([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => $consultation->id,
            'customer_id' => $consultation->customer_id,
            'amount_minor' => (int) $consultation->total_minor - (int) $consultation->tax_minor,
            'tax_minor' => $consultation->tax_minor,
            'total_minor' => $consultation->total_minor,
            'currency' => $consultation->currency,
            'provider' => $provider,
            'provider_order_id' => $providerOrderId,
            'provider_payment_id' => $providerPaymentId,
            'method' => 'card',
            'status' => 'pending',
            'metadata' => [],
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function walletBalances(int $lawyerProfileId): array
    {
        $wallet = LawyerWallet::query()->where('lawyer_profile_id', $lawyerProfileId)->first();

        if ($wallet === null) {
            return [];
        }

        return [
            'available_minor' => (int) $wallet->available_minor,
            'pending_minor' => (int) $wallet->pending_minor,
            'lifetime_earned_minor' => (int) $wallet->lifetime_earned_minor,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stripePayload(string $eventId, string $paymentIntentId): array
    {
        return [
            'id' => $eventId,
            'event_id' => $eventId,
            'type' => 'payment.captured',
            'data' => [
                'object' => [
                    'id' => $paymentIntentId,
                    'amount' => 125000,
                    'currency' => 'inr',
                    'status' => 'succeeded',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function razorpayPayload(string $eventId, string $orderId, string $paymentId): array
    {
        return [
            'id' => $eventId,
            'event_id' => $eventId,
            'event' => 'payment.captured',
            'created_at' => now()->timestamp,
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $paymentId,
                        'order_id' => $orderId,
                        'amount' => 125000,
                        'currency' => 'INR',
                        'status' => 'captured',
                        'method' => 'upi',
                    ],
                ],
                'order' => [
                    'entity' => [
                        'id' => $orderId,
                        'receipt' => 'consultation_hardening_001',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postStripeWebhook(array $payload, ?string $signatureOverride = null, ?int $timestamp = null): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signedAt = $timestamp ?? now()->getTimestamp();
        $signature = $signatureOverride ?? hash_hmac('sha256', $signedAt.'.'.$body, self::STRIPE_WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/v1/webhooks/payments/stripe',
            [],
            [],
            [],
            $this->transformHeadersToServerVars([
                'Content-Type' => 'application/json',
                'Stripe-Signature' => 't='.$signedAt.',v1='.$signature,
            ]),
            $body,
        );
    }
}
