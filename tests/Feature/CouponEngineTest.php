<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\CouponRedemption;
use App\Models\Payment;
use App\Models\PromotionalOffer;
use App\Models\User;
use App\Services\CouponService;
use App\Services\PaymentService;

class CouponEngineTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_fixed_coupon_preview_applies_backend_discount(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->fixed(5000)->create([
            'code' => 'SAVE500',
            'min_order_minor' => 10000,
        ]);

        $preview = app(CouponService::class)->preview('save500', $customer, 'consultation', 100000);

        $this->assertSame('SAVE500', $preview['code']);
        $this->assertSame(100000, $preview['original_minor']);
        $this->assertSame(5000, $preview['discount_minor']);
        $this->assertSame(95000, $preview['final_minor']);
    }

    public function test_percentage_coupon_is_capped_by_max_discount(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->percent(25, 15000)->create(['code' => 'QUARTER']);

        $preview = app(CouponService::class)->preview('QUARTER', $customer, 'consultation', 200000);

        $this->assertSame(15000, $preview['discount_minor']);
        $this->assertSame(185000, $preview['final_minor']);
    }

    public function test_percentage_coupon_never_exceeds_order_amount(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->percent(150)->create(['code' => 'OVER']);

        $preview = app(CouponService::class)->preview('OVER', $customer, 'document_analysis', 8000);

        $this->assertSame(8000, $preview['discount_minor']);
        $this->assertSame(0, $preview['final_minor']);
    }

    public function test_coupon_rejects_orders_below_minimum_amount(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->create(['code' => 'BIGONLY', 'min_order_minor' => 150000]);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('BIGONLY', $customer, 'consultation', 100000),
            'minimum amount',
        );
    }

    public function test_inactive_and_expired_coupons_fail_closed(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->create(['code' => 'OFF', 'is_active' => false]);
        PromotionalOffer::factory()->create(['code' => 'OLD', 'ends_at' => now()->subHour()]);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('OFF', $customer, 'consultation', 100000),
            'not active',
        );

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('OLD', $customer, 'consultation', 100000),
            'expired',
        );

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('MISSING', $customer, 'consultation', 100000),
            'not valid',
        );
    }

    public function test_coupon_service_scope_is_enforced(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->forService('written_advice')->create(['code' => 'ADVICEONLY']);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('ADVICEONLY', $customer, 'consultation', 100000),
            'cannot be used for this service',
        );

        $preview = app(CouponService::class)->preview('ADVICEONLY', $customer, 'written_advice', 100000);
        $this->assertSame(5000, $preview['discount_minor']);
    }

    public function test_usage_and_per_user_limits_are_enforced(): void
    {
        $customer = $this->userWithRoles(['customer']);
        PromotionalOffer::factory()->create(['code' => 'ONCE', 'usage_limit' => 1, 'used_count' => 1]);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('ONCE', $customer, 'consultation', 100000),
            'usage limit',
        );

        $perUser = PromotionalOffer::factory()->create(['code' => 'PERUSER', 'per_user_limit' => 1]);
        CouponRedemption::query()->create([
            'coupon_id' => $perUser->id,
            'user_id' => $customer->id,
            'service_type' => 'consultation',
            'original_amount_minor' => 100000,
            'discount_minor' => 5000,
            'final_amount_minor' => 95000,
            'currency' => 'INR',
            'status' => CouponRedemption::STATUS_APPLIED,
        ]);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('PERUSER', $customer, 'consultation', 100000),
            'already used this coupon',
        );
    }

    public function test_first_purchase_coupon_rejects_returning_customers(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        PromotionalOffer::factory()->create([
            'code' => 'WELCOME',
            'first_purchase_only' => true,
            'customer_group' => 'all',
        ]);

        Payment::query()->create([
            'consultation_id' => $consultation->id,
            'customer_id' => $customer->id,
            'amount_minor' => 1000,
            'tax_minor' => 0,
            'total_minor' => 1000,
            'currency' => 'INR',
            'provider' => 'manual',
            'status' => 'captured',
        ]);

        $this->expectCouponRejection(
            fn () => app(CouponService::class)->validate('WELCOME', $customer, 'consultation', 100000),
            'first purchase',
        );
    }

    public function test_admin_can_reserve_a_one_use_code_for_one_customer(): void
    {
        [$customer,$consultation] = $this->createAppointment();
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.offers.create'))->assertOk()->assertSee('One free consultation')->assertSee('recipient_email');
        $this->post(route('admin.offers.store'), ['recipient_email' => $customer->email, 'code' => 'ONECLIENT', 'title' => 'Free consultation', 'discount_type' => 'percent', 'discount_value' => 100, 'usage_limit' => 1, 'per_user_limit' => 1, 'applies_to_service' => 'consultation', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/coupons/assigned?consultation_id='.$consultation->id)->assertOk()->assertJsonPath('data.0.code', 'ONECLIENT');
        $other = $this->userWithRoles();
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/coupons/assigned?consultation_id='.$consultation->id)->assertNotFound();
        $this->expectCouponRejection(fn () => app(CouponService::class)->validate('ONECLIENT', $other, 'consultation', 100000), 'reserved');
    }

    public function test_one_free_paid_consultation_is_redeemed_once_without_a_gateway(): void
    {
        [$customer,$consultation] = $this->createAppointment();
        $coupon = PromotionalOffer::factory()->create(['code' => 'ONECALL', 'discount_type' => 'percent', 'discount_value' => 100, 'max_discount_minor' => null, 'applies_to_service' => 'consultation', 'usage_limit' => 1, 'per_user_limit' => 1]);
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/coupons/validate', ['consultation_id' => $consultation->id, 'code' => 'ONECALL'])->assertOk()->assertJsonPath('data.total_minor', 0);
        $this->withHeaders($this->idempotencyHeader())->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id, 'coupon_code' => 'ONECALL', 'method' => 'upi'])->assertCreated()->assertJsonPath('data.payment.total_minor', 0)->assertJsonPath('data.payment.status', 'captured')->assertJsonPath('data.payment.provider', 'coupon');
        $this->assertNotSame('pending_payment', $consultation->fresh()->status);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->expectCouponRejection(fn () => app(CouponService::class)->validate('ONECALL', $customer, 'consultation', 100000), 'usage limit');
    }

    public function test_checkout_applies_coupon_and_records_redemption(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $coupon = PromotionalOffer::factory()->fixed(10000)->create(['code' => 'TENOFF']);

        $preTax = (int) $consultation->total_minor - (int) $consultation->tax_minor;
        $tax = (int) $consultation->tax_minor;

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
                'method' => 'upi',
                'coupon_code' => 'TENOFF',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment.discount_minor', 10000)
            ->assertJsonPath('data.payment.amount_minor', $preTax - 10000)
            ->assertJsonPath('data.payment.total_minor', $preTax - 10000 + $tax)
            ->assertJsonPath('data.payment.coupon_id', $coupon->id);

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->assertSame(1, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseHas('coupon_redemptions', [
            'coupon_id' => $coupon->id,
            'payment_id' => $payment->id,
            'service_type' => 'consultation',
            'discount_minor' => 10000,
            'status' => CouponRedemption::STATUS_APPLIED,
        ]);
    }

    public function test_coupon_cannot_be_silently_dropped_when_a_payment_order_exists(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        PromotionalOffer::factory()->fixed(5000)->create(['code' => 'LATE']);

        app(PaymentService::class)->createOrder($customer, $consultation, 'upi');

        try {
            app(PaymentService::class)->createOrder($customer, $consultation, 'upi', 'LATE');
        } catch (ApiException $exception) {
            $this->assertSame('PAYMENT_ORDER_EXISTS', $exception->errorCode);

            return;
        }

        $this->fail('Expected a conflict when a coupon is supplied after an order exists.');
    }

    public function test_slow_checkout_gets_full_matching_window_and_failure_releases_coupon(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        [$customer, $consultation] = $this->createAppointment();
        $coupon = PromotionalOffer::factory()->fixed(10000)->create(['code' => 'MATCH']);
        $payment = app(PaymentService::class)->createOrder($customer, $consultation, 'upi', 'MATCH')['payment'];
        $consultation->update(['mode' => 'instant', 'scheduled_at' => null, 'expires_at' => now()->subMinute()]);
        $service = app(\App\Services\ConsultationService::class);
        $service->activateAfterPayment($consultation->refresh());
        $this->assertNull($consultation->refresh()->expires_at);
        $this->travel(15)->minutes();
        $service->expireStaleAssignments();
        $consultation->refresh();
        $this->assertSame('awaiting_assignment', $consultation->status);
        $service->transition($consultation, 'assignment_failed', 'system', null);
        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseHas('coupon_redemptions', [
            'payment_id' => $payment->id, 'status' => CouponRedemption::STATUS_RELEASED,
        ]);
    }

    public function test_failed_payment_releases_coupon_usage(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $coupon = PromotionalOffer::factory()->fixed(10000)->create(['code' => 'RETRY']);

        $result = app(PaymentService::class)->createOrder($customer, $consultation, 'upi', 'RETRY');
        $this->assertSame(1, (int) $coupon->fresh()->used_count);

        app(PaymentService::class)->markFailed($result['payment']);

        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseHas('coupon_redemptions', [
            'coupon_id' => $coupon->id,
            'payment_id' => $result['payment']->id,
            'status' => CouponRedemption::STATUS_RELEASED,
        ]);
    }

    public function test_coupon_validation_endpoint_requires_ownership(): void
    {
        [$owner, $consultation] = $this->createAppointment();
        PromotionalOffer::factory()->fixed(10000)->create(['code' => 'OWNED']);

        $stranger = $this->userWithRoles(['customer'], ['email' => 'stranger@example.test']);

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/coupons/validate', [
                'code' => 'OWNED',
                'consultation_id' => $consultation->id,
            ])
            ->assertForbidden();

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/coupons/validate', [
                'code' => 'OWNED',
                'consultation_id' => $consultation->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.discount_minor', 10000)
            ->assertJsonPath('data.final_minor', (int) $consultation->total_minor - (int) $consultation->tax_minor - 10000);
    }

    public function test_admin_can_create_a_coupon_with_engine_fields(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'code' => 'ADMIN10',
                'title' => 'Admin ten percent',
                'discount_type' => 'percent',
                'discount_value' => 10,
                'max_discount_minor' => 25000,
                'min_order_minor' => 50000,
                'usage_limit' => 50,
                'per_user_limit' => 1,
                'starts_at' => now()->subDay()->toDateTimeString(),
                'ends_at' => now()->addMonth()->toDateTimeString(),
                'applies_to_service' => 'consultation',
                'customer_group' => 'new',
                'first_purchase_only' => 1,
                'minimum_quantity' => 1,
                'combinable' => 1,
                'campaign_budget_minor' => 500000,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.offers.index'));

        $this->assertDatabaseHas('promotional_offers', [
            'code' => 'ADMIN10',
            'applies_to_service' => 'consultation',
            'customer_group' => 'new',
            'first_purchase_only' => true,
            'combinable' => true,
            'campaign_budget_minor' => 500000,
        ]);
    }

    public function test_admin_can_view_coupon_redemptions_report(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'redeemer@example.test']);
        $coupon = PromotionalOffer::factory()->create(['code' => 'REPORT']);

        CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'user_id' => $customer->id,
            'service_type' => 'consultation',
            'original_amount_minor' => 100000,
            'discount_minor' => 5000,
            'final_amount_minor' => 95000,
            'currency' => 'INR',
            'status' => CouponRedemption::STATUS_APPLIED,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.offers.redemptions', $coupon))
            ->assertOk()
            ->assertSee('REPORT')
            ->assertSee('redeemer@example.test');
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

    /**
     * @param  callable(): mixed  $callback
     */
    private function expectCouponRejection(callable $callback, string $messageFragment): void
    {
        try {
            $callback();
        } catch (ApiException $exception) {
            $this->assertSame('VALIDATION_FAILED', $exception->errorCode);
            $this->assertStringContainsString($messageFragment, $exception->getMessage());

            return;
        }

        $this->fail('Expected the coupon to be rejected.');
    }
}
