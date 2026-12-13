<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServiceOrderCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_generic_service_order_can_be_paid_without_a_consultation(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $order = ServiceOrder::query()->create([
            'customer_id' => $customer->id,
            'service_type' => 'generic_test',
            'status' => ServiceOrder::STATUS_PENDING_PAYMENT,
            'amount_minor' => 50000,
            'tax_minor' => 0,
            'discount_minor' => 0,
            'total_minor' => 50000,
            'platform_commission_minor' => 10000,
            'lawyer_payout_minor' => 40000,
            'currency' => 'INR',
            'price_snapshot' => [],
            'metadata' => [],
        ]);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/service-orders/'.$order->public_id.'/payment-orders', [
                'method' => 'card',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.service_order_id', $order->id)
            ->assertJsonPath('data.checkout.type', 'manual');

        $payment = Payment::query()
            ->where('public_id', $response->json('data.payment.public_id'))
            ->firstOrFail();

        $this->assertSame($order->id, $payment->service_order_id);
        $this->assertNull($payment->consultation_id);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_b0_generic_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $order->refresh();

        $this->assertSame(ServiceOrder::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertDatabaseCount('consultations', 0);
        $this->assertDatabaseHas('invoices', [
            'service_order_id' => $order->id,
            'invoice_type' => 'customer',
        ]);
        $this->assertGreaterThan(0, LedgerEntry::query()->where('service_order_id', $order->id)->count());
    }

    public function test_service_order_payment_order_is_idempotent(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $order = ServiceOrder::factory()->create([
            'customer_id' => $customer->id,
            'service_type' => 'generic_test',
        ]);

        $key = $this->idempotencyHeader();

        $first = $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/service-orders/'.$order->public_id.'/payment-orders')
            ->assertCreated();

        $second = $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/service-orders/'.$order->public_id.'/payment-orders')
            ->assertCreated();

        $this->assertSame(
            $first->json('data.payment.public_id'),
            $second->json('data.payment.public_id'),
        );
        $this->assertSame(1, Payment::query()->where('service_order_id', $order->id)->count());
    }

    public function test_another_customer_cannot_pay_or_view_a_service_order(): void
    {
        $owner = $this->userWithRoles(['customer']);
        $other = $this->userWithRoles(['customer']);

        $order = ServiceOrder::factory()->create([
            'customer_id' => $owner->id,
            'service_type' => 'generic_test',
        ]);

        $this->actingAs($other, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/service-orders/'.$order->public_id.'/payment-orders')
            ->assertForbidden();

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/v1/service-orders/'.$order->public_id)
            ->assertForbidden();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/service-orders/'.$order->public_id)
            ->assertOk()
            ->assertJsonPath('data.public_id', $order->public_id);
    }

    public function test_service_order_refund_marks_order_refunded_and_posts_reversal(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $order = ServiceOrder::factory()->create([
            'customer_id' => $customer->id,
            'service_type' => 'generic_test',
        ]);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/service-orders/'.$order->public_id.'/payment-orders')
            ->assertCreated();

        $payment = Payment::query()
            ->where('public_id', $created->json('data.payment.public_id'))
            ->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_b0_refund_001',
            ])
            ->assertOk();

        $refund = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => (int) $payment->total_minor,
                'reason' => 'Customer changed their mind',
            ])
            ->assertCreated()
            ->assertJsonPath('data.service_order_id', $order->id)
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame(ServiceOrder::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'service_order_id' => $order->id,
            'status' => 'completed',
        ]);

        $refundId = Refund::query()
            ->where('public_id', $refund->json('data.public_id'))
            ->value('id');

        $this->assertNotNull($refundId);
        $this->assertGreaterThan(0, LedgerEntry::query()->where('refund_id', $refundId)->count());
    }

    public function test_service_order_subject_check_rejects_missing_payment_subjects(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->expectException(QueryException::class);

        DB::table('payments')->insert([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => null,
            'service_order_id' => null,
            'customer_id' => $customer->id,
            'amount_minor' => 100,
            'tax_minor' => 0,
            'total_minor' => 100,
            'currency' => 'INR',
            'provider' => 'manual',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
