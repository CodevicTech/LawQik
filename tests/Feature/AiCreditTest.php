<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\AiCreditPackage;
use App\Models\AiUsageLog;
use App\Models\CreditTransaction;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CreditService;

class AiCreditTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.default_gateway' => 'manual']);
        SystemSetting::query()->updateOrCreate(
            ['key' => 'ai.free_questions'],
            ['value' => 3, 'description' => 'Test override'],
        );
    }

    public function test_free_questions_are_used_before_credits_are_debited(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $creditService = app(CreditService::class);
        $creditService->grant($customer, 5, 'Test grant', 'grant-free-quota');

        for ($index = 1; $index <= 3; $index++) {
            $this->assertNull($creditService->debitAfterSuccess($customer, 'answer-free-'.$index));
            $this->logUsage($customer, 'success', 'free-'.$index);
        }

        $this->assertSame(0, $creditService->freeRemaining($customer));
        $this->assertSame(5, $creditService->balance($customer));

        $debit = $creditService->debitAfterSuccess($customer, 'answer-paid-1');

        $this->assertNotNull($debit);
        $this->assertSame(CreditTransaction::TYPE_DEBIT, $debit->type);
        $this->assertSame(4, $creditService->balance($customer));
    }

    public function test_failed_and_refused_requests_never_consume_a_credit(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $creditService = app(CreditService::class);
        $creditService->grant($customer, 2, 'Test grant', 'grant-failed-request');

        $this->logUsage($customer, AiUsageLog::STATUS_FAILED, 'failed-1');
        $this->logUsage($customer, AiUsageLog::STATUS_REFUSED, 'refused-1');

        $this->assertSame(3, $creditService->freeRemaining($customer));
        $this->assertSame(2, $creditService->balance($customer));
        $this->assertSame(0, CreditTransaction::query()->where('type', CreditTransaction::TYPE_DEBIT)->count());
    }

    public function test_duplicate_successful_request_does_not_double_debit(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $creditService = app(CreditService::class);
        $creditService->grant($customer, 5, 'Test grant', 'grant-duplicate');

        for ($index = 1; $index <= 3; $index++) {
            $creditService->debitAfterSuccess($customer, 'dup-free-'.$index);
            $this->logUsage($customer, 'success', 'dup-free-'.$index);
        }

        $first = $creditService->debitAfterSuccess($customer, 'duplicate-answer');
        $second = $creditService->debitAfterSuccess($customer, 'duplicate-answer');

        $this->assertNotNull($first);
        $this->assertSame($first->id, $second?->id);
        $this->assertSame(1, CreditTransaction::query()->where('type', CreditTransaction::TYPE_DEBIT)->count());
        $this->assertSame(4, $creditService->balance($customer));
    }

    public function test_customer_can_purchase_credits_and_payment_grants_them(): void
    {
        $customer = $this->userWithRoles(['customer']);
        AiCreditPackage::factory()->create([
            'code' => 'TEST25',
            'credits' => 25,
            'price_minor' => 25000,
        ]);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/credits/purchases', ['package_code' => 'test25'])
            ->assertCreated()
            ->assertJsonPath('data.service_order.status', 'pending_payment')
            ->assertJsonPath('data.credits', 25);

        $order = ServiceOrder::query()
            ->where('public_id', $response->json('data.service_order.public_id'))
            ->firstOrFail();
        $payment = Payment::query()->where('service_order_id', $order->id)->firstOrFail();

        $this->assertSame('ai_credits', $order->service_type);
        $this->assertSame(0, app(CreditService::class)->balance($customer));

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_ai_credits_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $this->assertSame(25, app(CreditService::class)->balance($customer));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertTrue((bool) data_get($order->metadata ?? [], 'non_withdrawable'));
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'ai_credits.purchased',
        ]);
    }

    public function test_refund_reverses_credits_without_a_negative_balance(): void
    {
        $customer = $this->userWithRoles(['customer']);
        AiCreditPackage::factory()->create([
            'code' => 'REFUND10',
            'credits' => 10,
            'price_minor' => 10000,
        ]);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/credits/purchases', ['package_code' => 'REFUND10'])
            ->assertCreated();

        $order = ServiceOrder::query()
            ->where('public_id', $response->json('data.service_order.public_id'))
            ->firstOrFail();
        $payment = Payment::query()->where('service_order_id', $order->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_ai_refund_001',
            ])
            ->assertOk();

        app(CreditService::class)->debit($customer, 4, 'Spent on AI question', 'spent-before-refund');
        $this->assertSame(6, app(CreditService::class)->balance($customer));

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => $payment->total_minor,
                'reason' => 'Customer requested a refund.',
            ])
            ->assertCreated();

        $this->assertSame(0, app(CreditService::class)->balance($customer));
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'ai_credits.refunded',
        ]);
    }

    public function test_credit_balance_can_never_become_negative(): void
    {
        $customer = $this->userWithRoles(['customer']);

        try {
            app(CreditService::class)->debit($customer, 1, 'Unpaid question');
        } catch (ApiException $exception) {
            $this->assertSame('INSUFFICIENT_CREDITS', $exception->errorCode);
            $this->assertSame(0, app(CreditService::class)->balance($customer));
            $this->assertSame(0, CreditTransaction::query()->count());

            return;
        }

        $this->fail('Expected a debit without credits to be rejected.');
    }

    public function test_admin_can_manage_packages_and_view_usage_report(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer']);
        $this->logUsage($customer, 'failed', 'admin-report-request');

        $this->actingAs($admin)
            ->post('/admin/ai-credits', [
                'code' => 'admin25',
                'name' => 'Admin package',
                'credits' => 25,
                'price_minor' => 25000,
                'currency' => 'INR',
                'sort_order' => 9,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.ai-credits.index'));

        $this->assertDatabaseHas('ai_credit_packages', ['code' => 'ADMIN25', 'credits' => 25]);

        $this->actingAs($admin)
            ->get('/admin/ai-credits')
            ->assertOk()
            ->assertSee('ADMIN25');

        $this->actingAs($admin)
            ->get('/admin/ai-credits/usage')
            ->assertOk()
            ->assertSee('AI usage & cost');
    }

    /**
     * @param  'success'|'failed'|'refused'  $status
     */
    private function logUsage(User $customer, string $status, string $requestId): AiUsageLog
    {
        return AiUsageLog::query()->create([
            'user_id' => $customer->id,
            'request_id' => $requestId,
            'provider' => 'openai_compatible',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'cost_minor' => 0,
            'status' => $status,
            'latency_ms' => 100,
            'metadata' => [],
        ]);
    }
}
