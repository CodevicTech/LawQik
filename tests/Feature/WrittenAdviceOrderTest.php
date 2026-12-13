<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExpertiseSubcategory;
use App\Models\LawyerWallet;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\User;
use App\Models\WrittenAdviceOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WrittenAdviceOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
        Storage::fake('private');
    }

    public function test_customer_can_purchase_written_advice_and_payment_opens_the_queue(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/written-advice/orders', [
                'subcategory_id' => $subcategory->id,
                'subject' => 'Boundary wall dispute',
                'question' => 'My neighbour built a wall over the boundary. What can I do?',
            ])
            ->assertCreated()
            ->assertJsonPath('data.written_advice_order.status', 'pending_payment')
            ->assertJsonPath('data.written_advice_order.followup_limit', 2)
            ->assertJsonPath('data.payment.status', 'pending');

        $order = WrittenAdviceOrder::query()
            ->where('public_id', $response->json('data.written_advice_order.public_id'))
            ->firstOrFail();

        $payment = Payment::query()->where('service_order_id', $order->service_order_id)->firstOrFail();

        $this->assertSame($subcategory->id, $order->subcategory_id);
        $this->assertSame(99900, (int) $order->serviceOrder->total_minor);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_written_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $order->refresh();

        $this->assertSame(WrittenAdviceOrder::STATUS_AWAITING_LAWYER, $order->status);
        $this->assertNotNull($order->response_deadline_at);
        $this->assertSame('paid', $order->serviceOrder->status);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1);
    }

    public function test_lawyer_accepts_delivers_and_customer_completes_with_limited_followups(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.lawyer_profile_id', $profile->id);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/written-advice/orders/'.$order->public_id.'/deliverables', [
                'file' => UploadedFile::fake()->create('advice.pdf', 40, 'application/pdf'),
                'note' => 'Please find the written opinion attached.',
            ])
            ->assertOk()
            ->assertJsonPath('data.written_advice_order.status', 'delivered');

        $order->refresh();
        $this->assertNotNull($order->deliverable_attachment_id);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', [
                'body' => 'First follow up',
            ])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'follow_up');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', [
                'body' => 'Second follow up',
            ])
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', [
                'body' => 'Third follow up should fail',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'FOLLOWUP_LIMIT_REACHED');

        $this->assertSame(2, $order->fresh()->followups_used);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('pending_earnings', [
            'service_order_id' => $order->service_order_id,
            'lawyer_profile_id' => $profile->id,
            'net_minor' => 80000,
        ]);

        $wallet = LawyerWallet::query()->where('lawyer_profile_id', $profile->id)->firstOrFail();
        $this->assertSame(80000, (int) $wallet->available_minor);
    }

    public function test_three_followups_are_allowed_when_configured(): void
    {
        ServiceFee::query()->where('service_type', 'written_advice')->update(['followup_limit' => 3]);

        [$customer, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/accept')
            ->assertOk();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/written-advice/orders/'.$order->public_id.'/deliverables', [
                'file' => UploadedFile::fake()->create('advice.pdf', 20, 'application/pdf'),
            ])
            ->assertOk();

        $this->assertSame(3, $order->fresh()->followup_limit);

        foreach (['One', 'Two', 'Three'] as $body) {
            $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', ['body' => $body])
                ->assertCreated();
        }

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', ['body' => 'Four'])
            ->assertStatus(409);

        $this->assertSame(3, $order->fresh()->followups_used);
    }

    public function test_other_users_cannot_view_or_act_on_a_written_advice_order(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $otherCustomer = $this->userWithRoles(['customer']);

        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders/'.$order->public_id)
            ->assertForbidden();

        $unrelatedLawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($unrelatedLawyer);

        $this->actingAs($unrelatedLawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/written-advice/orders/'.$order->public_id.'/deliverables', [
                'file' => UploadedFile::fake()->create('advice.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders/'.$order->public_id)
            ->assertOk();
    }

    public function test_customer_can_cancel_a_request_before_delivery(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/cancel', [
                'reason' => 'No longer needed',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertSame('refunded', $order->serviceOrder->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'service_order_id' => $order->service_order_id,
            'status' => 'completed',
        ]);
    }

    public function test_expired_request_is_refunded_and_expired(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $order->update(['response_deadline_at' => now()->subHour()]);

        $this->artisan('written-advice:expire')->assertExitCode(0);

        $order->refresh();

        $this->assertSame(WrittenAdviceOrder::STATUS_REFUNDED, $order->status);
        $this->assertSame('no_lawyer_response', $order->cancellation_reason);
        $this->assertDatabaseHas('refunds', [
            'service_order_id' => $order->service_order_id,
            'status' => 'completed',
        ]);
    }

    public function test_customer_can_open_a_dispute_after_delivery(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/accept')
            ->assertOk();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/written-advice/orders/'.$order->public_id.'/deliverables', [
                'file' => UploadedFile::fake()->create('advice.pdf', 20, 'application/pdf'),
            ])
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/dispute', [
                'reason' => 'The advice did not address my question.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open');

        $this->assertSame(WrittenAdviceOrder::STATUS_DISPUTED, $order->fresh()->status);
        $this->assertDatabaseHas('disputes', [
            'service_order_id' => $order->service_order_id,
            'status' => 'open',
        ]);
    }

    public function test_deliverable_attachments_are_private_to_participants(): void
    {
        [$customer, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/accept')
            ->assertOk();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/written-advice/orders/'.$order->public_id.'/deliverables', [
                'file' => UploadedFile::fake()->create('advice.pdf', 20, 'application/pdf'),
            ])
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders/'.$order->public_id.'/attachments')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $otherCustomer = $this->userWithRoles(['customer']);

        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders/'.$order->public_id.'/attachments')
            ->assertForbidden();

        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages')
            ->assertForbidden();
    }

    public function test_lawyer_must_accept_before_messaging_the_customer(): void
    {
        [, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', [
                'body' => 'I can help with this.',
            ])
            ->assertForbidden();

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/accept')
            ->assertOk();

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/messages', [
                'body' => 'I have started reviewing your documents.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'answer');
    }

    public function test_lawyer_can_decline_and_request_stays_open(): void
    {
        [, $order] = $this->createPaidOrder();

        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/written-advice/orders/'.$order->public_id.'/reject', [
                'reason' => 'Outside my practice area.',
            ])
            ->assertOk();

        $order->refresh();

        $this->assertSame(WrittenAdviceOrder::STATUS_AWAITING_LAWYER, $order->status);
        $this->assertNull($order->lawyer_profile_id);
    }

    /**
     * @return array{0: User, 1: WrittenAdviceOrder}
     */
    private function createPaidOrder(): array
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/written-advice/orders', [
                'subcategory_id' => $subcategory->id,
                'subject' => 'Tenancy deposit dispute',
                'question' => 'My landlord has not returned my security deposit. What are my remedies?',
            ])
            ->assertCreated();

        $order = WrittenAdviceOrder::query()
            ->where('public_id', $response->json('data.written_advice_order.public_id'))
            ->firstOrFail();

        $payment = Payment::query()->where('service_order_id', $order->service_order_id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_'.Str::lower(Str::random(10)),
            ])
            ->assertOk();

        return [$customer, $order->fresh()];
    }
}
