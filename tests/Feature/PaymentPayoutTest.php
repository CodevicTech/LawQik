<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentPayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_payment_order_is_idempotent_and_verification_captures_payment(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $key = $this->idempotencyHeader();

        $first = $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
                'method' => 'card',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.method', 'card')
            ->assertJsonPath('data.checkout.type', 'manual');

        $second = $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
                'method' => 'card',
            ])
            ->assertCreated();

        $this->assertSame(
            $first->json('data.payment.public_id'),
            $second->json('data.payment.public_id')
        );
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_transactions', 1);

        $payment = $this->paymentFor($consultation);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.public_id', $payment->public_id);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_manual_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('data.provider_payment_id', 'pay_manual_001');

        $this->assertDatabaseCount('payment_transactions', 2);
        $this->assertDatabaseCount('ledger_entries', 4);
        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $offer = $consultation->offers()->firstOrFail();
        $this->actingAs($offer->lawyerProfile->user, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/accept')
            ->assertOk();
        $this->assertSame('accepted', $consultation->fresh()->status);
        $this->assertDatabaseHas('invoices', [
            'consultation_id' => $consultation->id,
            'invoice_type' => 'customer',
        ]);
    }

    public function test_duplicate_verification_with_idempotency_key_is_harmless(): void
    {
        [$customer, $consultation] = $this->createAppointment();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        $payment = $this->paymentFor($consultation);
        $verifyKey = $this->idempotencyHeader();

        $first = $this->actingAs($customer, 'sanctum')
            ->withHeaders($verifyKey)
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_manual_idempotent_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $second = $this->actingAs($customer, 'sanctum')
            ->withHeaders($verifyKey)
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_manual_idempotent_001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $this->assertSame($first->json('data.public_id'), $second->json('data.public_id'));
        $this->assertDatabaseCount('payment_transactions', 2);
        $this->assertDatabaseCount('ledger_entries', 4);
        $this->assertDatabaseCount('idempotency_keys', 3);
    }

    public function test_full_refund_updates_payment_and_consultation_statuses(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($customer, $consultation);

        $refundResponse = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => $payment->total_minor,
                'reason' => 'Customer changed their mind.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.amount_minor', $payment->total_minor);

        $this->assertSame(
            'manual_refund_'.$refundResponse->json('data.public_id'),
            $refundResponse->json('data.provider_refund_id')
        );

        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('refunded', $consultation->fresh()->status);
        $this->assertDatabaseCount('ledger_entries', 10);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/refunds')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.status', 'completed');
    }

    public function test_payment_webhook_is_recorded_once_and_processed_synchronously(): void
    {
        [$customer, $consultation] = $this->createAppointment();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        $payment = $this->paymentFor($consultation);

        $payload = [
            'id' => 'evt_manual_capture_001',
            'type' => 'payment.captured',
            'data' => [
                'order_id' => $payment->provider_order_id,
                'object' => ['id' => 'pay_manual_webhook_001'],
            ],
        ];

        $this->postJson('/api/v1/webhooks/payments/manual', $payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.queued', true);

        $webhook = WebhookEvent::query()->where('event_id', 'evt_manual_capture_001')->firstOrFail();
        $this->assertSame('processed', $webhook->status);
        $this->assertSame(1, (int) $webhook->attempts);
        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('offer_sent', $consultation->fresh()->status);

        $this->postJson('/api/v1/webhooks/payments/manual', $payload)
            ->assertOk()
            ->assertJsonPath('data.queued', false);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_lawyer_can_manage_payout_account_and_withdrawal_lifecycle(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $admin = $this->userWithRoles(['admin']);

        $wallet = $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update(['available_minor' => 50000]);

        $account = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payout-accounts', [
                'type' => 'bank',
                'holder_name' => 'Advocate Kumar',
                'bank_name' => 'State Bank',
                'account_number' => '12345678901',
                'ifsc' => 'SBIN0001234',
                'is_default' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'bank')
            ->assertJsonPath('data.account_number_last4', '8901')
            ->assertJsonPath('data.bank_code', 'SBIN0001234')
            ->assertJsonPath('data.is_default', true);

        $accountId = (int) $account->json('data.id');
        $stored = PayoutAccount::query()->findOrFail($accountId);
        $this->assertNotSame('12345678901', $stored->account_number_enc);
        $stored->update(['is_verified' => true]);

        $upiAccount = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payout-accounts', [
                'type' => 'upi',
                'holder_name' => 'Advocate Kumar',
                'upi_id' => 'advocate.kumar@upi',
                'is_default' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.upi_id', 'advocate.kumar@upi');

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/payout-accounts')
            ->assertOk()
            ->assertJsonFragment(['id' => $accountId])
            ->assertJsonFragment(['id' => (int) $upiAccount->json('data.id')]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.available_minor', 50000)
            ->assertJsonPath('data.currency', 'INR');

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $accountId,
                'amount_minor' => 20000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.amount_minor', 20000);

        $this->assertSame(20000, (int) $wallet->fresh()->pending_minor);

        $firstWithdrawal = WithdrawalRequest::query()->latest('id')->firstOrFail();
        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/withdrawals/'.$firstWithdrawal->public_id.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertSame(0, (int) $wallet->fresh()->pending_minor);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $accountId,
                'amount_minor' => 30000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested');

        $withdrawal = WithdrawalRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/review', [
                'decision' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/mark-paid', [
                'reference' => 'NEFT-2026-001',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.failure_reason', null);

        $this->assertSame(20000, (int) $wallet->fresh()->available_minor);
        $this->assertSame(0, (int) $wallet->fresh()->pending_minor);
        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $withdrawal->id,
            'provider_reference' => 'NEFT-2026-001',
        ]);
        $this->assertDatabaseCount('ledger_entries', 6);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/wallet/transactions')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['direction' => 'debit', 'amount_minor' => 30000]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/withdrawals')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2);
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

    private function paymentFor(Consultation $consultation): Payment
    {
        return Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
    }

    private function capturePayment(User $customer, Consultation $consultation): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        $payment = $this->paymentFor($consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_manual_refund_001',
            ])
            ->assertOk();

        return $payment->fresh();
    }
}
