<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    private const KEY_ID = 'rzp_test_public_key';

    private const KEY_SECRET = 'rzp_test_private_secret';

    private const ORDER_ID = 'order_test_001';

    private const PAYMENT_ID = 'pay_test_001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config([
            'payment.default_gateway' => 'razorpay',
            'payment.gateways.razorpay.key_id' => self::KEY_ID,
            'payment.gateways.razorpay.key_secret' => self::KEY_SECRET,
            'payment.gateways.razorpay.webhook_secret' => 'whsec_test_secret',
        ]);
    }

    public function test_valid_signature_captures_payment_after_provider_cross_checks(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $this->fakeRazorpay((int) $consultation->total_minor);
        $payment = $this->createOrder($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'razorpay_payment_id' => self::PAYMENT_ID,
                'razorpay_order_id' => self::ORDER_ID,
                'razorpay_signature' => $this->signature(self::ORDER_ID, self::PAYMENT_ID),
                'method' => 'upi',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('data.provider_payment_id', self::PAYMENT_ID);

        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $this->assertNull($consultation->fresh()->lawyer_profile_id);
        $this->assertDatabaseCount('ledger_entries', 4);
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/orders/'.self::ORDER_ID));
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/payments/'.self::PAYMENT_ID));
    }

    public function test_tampered_signature_fails_verification_and_marks_payment_failed(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $this->fakeRazorpay((int) $consultation->total_minor);
        $payment = $this->createOrder($customer, $consultation);
        $signature = $this->signature(self::ORDER_ID, self::PAYMENT_ID);
        $tampered = substr($signature, 0, -1).($signature[strlen($signature) - 1] === 'a' ? 'b' : 'a');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'razorpay_payment_id' => self::PAYMENT_ID,
                'razorpay_order_id' => self::ORDER_ID,
                'razorpay_signature' => $tampered,
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_FAILED');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('signature_mismatch', data_get($payment->fresh()->metadata, 'last_verification.reason'));
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/payments/'));
    }

    public function test_mismatched_order_id_is_rejected(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $this->fakeRazorpay((int) $consultation->total_minor);
        $payment = $this->createOrder($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'razorpay_payment_id' => self::PAYMENT_ID,
                'razorpay_order_id' => 'order_wrong_001',
                'razorpay_signature' => $this->signature('order_wrong_001', self::PAYMENT_ID),
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_FAILED');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('order_mismatch', data_get($payment->fresh()->metadata, 'last_verification.reason'));
    }

    public function test_mismatched_payment_amount_is_rejected(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $amount = (int) $consultation->total_minor;
        $this->fakeRazorpay($amount, 'INR', $amount + 500);
        $payment = $this->createOrder($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'razorpay_payment_id' => self::PAYMENT_ID,
                'razorpay_order_id' => self::ORDER_ID,
                'razorpay_signature' => $this->signature(self::ORDER_ID, self::PAYMENT_ID),
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_FAILED');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('amount_mismatch', data_get($payment->fresh()->metadata, 'last_verification.reason'));
    }

    public function test_mismatched_payment_currency_is_rejected(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $amount = (int) $consultation->total_minor;
        $this->fakeRazorpay($amount, 'INR', $amount, 'USD');
        $payment = $this->createOrder($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => self::PAYMENT_ID,
                'provider_order_id' => self::ORDER_ID,
                'signature' => $this->signature(self::ORDER_ID, self::PAYMENT_ID),
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_FAILED');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('currency_mismatch', data_get($payment->fresh()->metadata, 'last_verification.reason'));
    }

    public function test_create_order_returns_method_aware_checkout_without_secret(): void
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => self::ORDER_ID,
                'amount' => 125000,
                'currency' => 'INR',
            ]),
        ]);
        $gateway = $this->app->make(PaymentManager::class)->gateway('razorpay');

        foreach (['upi', 'card', 'netbanking'] as $method) {
            $result = $gateway->createOrder('consultation_ref_001', 125000, 'INR', [
                'method' => $method,
                'prefill' => [
                    'name' => 'Asha Kumar',
                    'email' => 'asha@example.com',
                    'contact' => '9876543210',
                    'vpa' => 'asha@upi',
                    'bank' => 'HDFC0001234',
                ],
                'notes' => ['consultation_public_id' => 'consultation_001'],
                'key_secret' => 'must-not-leak',
            ]);
            $checkout = $result['checkout'];

            $this->assertSame(self::ORDER_ID, $result['provider_order_id']);
            $this->assertSame(self::KEY_ID, $checkout['key_id']);
            $this->assertSame($method, $checkout['method']);
            $this->assertTrue($checkout['checkout_options']['method'][$method]);
            $this->assertSame('asha@example.com', $checkout['checkout_options']['prefill']['email']);
            $this->assertSame('consultation_001', $checkout['checkout_options']['notes']['consultation_public_id']);
            $this->assertStringNotContainsString(self::KEY_SECRET, json_encode($result, JSON_THROW_ON_ERROR));
            $this->assertStringNotContainsString('must-not-leak', json_encode($result, JSON_THROW_ON_ERROR));

            if ($method === 'upi') {
                $this->assertSame('collect', $checkout['checkout_options']['upi']['flow']);
            }

            if ($method === 'netbanking') {
                $this->assertSame('HDFC0001234', $checkout['checkout_options']['prefill']['bank']);
            }
        }

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/orders')
            && ! str_contains(json_encode($request->data(), JSON_THROW_ON_ERROR), 'must-not-leak'));
    }

    public function test_capture_posts_amount_and_currency_to_razorpay(): void
    {
        $this->fakeRazorpay(40000);
        $result = $this->app->make(PaymentManager::class)
            ->gateway('razorpay')
            ->capture(self::PAYMENT_ID, 40000, 'INR', 'capture_reference_001');

        $this->assertSame(self::PAYMENT_ID, $result['provider_payment_id']);
        $this->assertSame('captured', $result['status']);
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/payments/'.self::PAYMENT_ID.'/capture')
            && $request['amount'] === 40000
            && $request['currency'] === 'INR');
    }

    public function test_stripe_and_manual_capture_are_available(): void
    {
        config(['payment.gateways.stripe.key' => 'sk_test_key']);
        Http::fake([
            'api.stripe.com/v1/payment_intents/*' => Http::response([
                'id' => 'pi_test_001',
                'status' => 'succeeded',
            ]),
        ]);
        $manager = $this->app->make(PaymentManager::class);

        $stripe = $manager->gateway('stripe')->capture('pi_test_001', 40000, 'INR', 'capture_reference_002');
        $manual = $manager->gateway('manual')->capture('manual_001', 40000, 'INR', 'capture_reference_003');

        $this->assertSame('pi_test_001', $stripe['provider_payment_id']);
        $this->assertSame('captured', $stripe['status']);
        $this->assertSame('manual_001', $manual['provider_payment_id']);
        $this->assertSame('captured', $manual['status']);
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/payment_intents/pi_test_001/capture')
            && $request['amount_to_capture'] === 40000);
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

    private function createOrder(User $customer, Consultation $consultation): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
                'method' => 'upi',
            ])
            ->assertCreated();

        return Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
    }

    private function fakeRazorpay(
        int $amount,
        string $currency = 'INR',
        ?int $paymentAmount = null,
        ?string $paymentCurrency = null,
        ?string $paymentOrderId = null,
        string $paymentStatus = 'captured',
    ): void {
        $order = [
            'id' => self::ORDER_ID,
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'created',
        ];
        $payment = [
            'id' => self::PAYMENT_ID,
            'order_id' => $paymentOrderId ?? self::ORDER_ID,
            'amount' => $paymentAmount ?? $amount,
            'currency' => $paymentCurrency ?? $currency,
            'status' => $paymentStatus,
            'method' => 'upi',
        ];

        Http::fake(function (HttpRequest $request) use ($order, $payment) {
            $url = $request->url();

            if ($request->method() === 'POST' && str_ends_with($url, '/orders')) {
                return Http::response($order);
            }

            if ($request->method() === 'GET' && str_contains($url, '/orders/')) {
                return Http::response($order);
            }

            if ($request->method() === 'GET' && str_contains($url, '/payments/')) {
                return Http::response($payment);
            }

            if ($request->method() === 'POST' && str_contains($url, '/capture')) {
                return Http::response(array_merge($payment, ['status' => 'captured']));
            }

            return Http::response(['error' => 'not_found'], 404);
        });
    }

    private function signature(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId.'|'.$paymentId, self::KEY_SECRET);
    }
}
