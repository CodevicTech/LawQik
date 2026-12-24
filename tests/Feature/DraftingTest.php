<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DraftingOrder;
use App\Models\DraftingVersion;
use App\Models\User;
use App\Services\AiProvider;

class DraftingTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.default_gateway' => 'manual']);

        $this->app->bind(AiProvider::class, fn (): AiProvider => new class implements AiProvider
        {
            public function answer(string $systemPrompt, string $question, string $language): array
            {
                return [
                    'text' => "AI preliminary draft. An advocate must review this before delivery.\nParties: Landlord and Tenant.",
                    'prompt_tokens' => 100,
                    'completion_tokens' => 50,
                    'cost_minor' => 2,
                ];
            }
        });
    }

    public function test_paid_order_generates_ai_draft_that_is_never_approved(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $this->assertSame(DraftingOrder::STATUS_AWAITING_REVIEW, $order->fresh()->status);

        $version = $order->fresh()->versions()->firstOrFail();
        $this->assertSame(DraftingVersion::AUTHOR_AI, $version->author_role);
        $this->assertSame(false, (bool) $version->is_approved);
        $this->assertSame(false, (bool) $version->metadata['advocate_approved']);
        $this->assertSame(true, (bool) $version->metadata['ai_generated']);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'drafting.awaiting_review',
        ]);
    }

    public function test_customer_cannot_access_deliverable_before_advocate_approval(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/drafting/orders/'.$order->public_id.'/deliverable')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DRAFT_NOT_APPROVED');
    }

    public function test_ai_version_cannot_be_approved(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => 'draft-lawyer@example.test']);
        $order = $this->paidOrder($customer);
        $order->update(['assigned_lawyer_id' => $lawyer->id]);
        $aiVersion = $order->fresh()->versions()->firstOrFail();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders/'.$order->public_id.'/versions/'.$aiVersion->public_id.'/approve', [])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AI_DRAFT_CANNOT_BE_APPROVED');
    }

    public function test_only_advocate_approved_content_is_delivered(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => 'draft-approver@example.test']);
        $otherLawyer = $this->userWithRoles(['lawyer'], ['email' => 'draft-other@example.test']);
        $order = $this->paidOrder($customer);
        $order->update(['assigned_lawyer_id' => $lawyer->id]);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders/'.$order->public_id.'/versions', [
                'content' => 'Advocate-reviewed final draft with complete terms.',
                'approve' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_approved', true);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders/'.$order->public_id.'/deliver', [])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/drafting/orders/'.$order->public_id.'/deliverable')
            ->assertOk()
            ->assertJsonPath('data.content', 'Advocate-reviewed final draft with complete terms.')
            ->assertJsonPath('data.version.metadata.advocate_approved', true)
            ->assertJsonPath('data.version.author_role', 'lawyer');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'drafting.approved',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'drafting.delivered',
        ]);

        $this->actingAs($otherLawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders/'.$order->public_id.'/versions', [
                'content' => 'Unauthorized edit.',
            ])
            ->assertForbidden();
    }

    public function test_customer_can_cancel_and_refund_a_draft(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders/'.$order->public_id.'/cancel', [
                'reason' => 'No longer needed',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertDatabaseHas('refunds', [
            'service_order_id' => $order->service_order_id,
            'status' => 'completed',
        ]);
    }

    public function test_lawyer_queue_is_restricted_to_staff(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/drafting/lawyer/queue')
            ->assertForbidden();
    }

    private function paidOrder(User $customer): DraftingOrder
    {
        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/drafting/orders', [
                'draft_type' => 'rental_agreement',
                'language' => 'en',
                'inputs' => [
                    'landlord' => 'Test Landlord',
                    'tenant' => 'Test Tenant',
                    'monthly_rent' => '15000 INR',
                ],
            ])
            ->assertCreated();

        $order = DraftingOrder::query()
            ->where('public_id', $response->json('data.drafting_order.public_id'))
            ->firstOrFail();

        $payment = $response->json('data.payment');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment['public_id'].'/verify', [
                'provider_payment_id' => 'pay_draft_'.$order->id,
            ])
            ->assertOk();

        return $order->fresh();
    }
}
