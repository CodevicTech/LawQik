<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\PendingEarning;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use App\Services\PayoutService;
use Illuminate\Support\Facades\DB;

class AdminFinanceManagementTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_admin_can_list_and_capture_a_payment(): void
    {
        $admin = $this->adminUser();
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createPendingPayment($customer, $consultation);

        $this->actingAs($admin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee($payment->public_id);

        $this->actingAs($admin)
            ->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee($payment->public_id)
            ->assertSee('Capture payment');

        $this->actingAs($admin)
            ->post(route('admin.payments.capture', $payment), ['provider_payment_id' => 'admin_capture_001'])
            ->assertRedirect();

        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('admin_capture_001', $payment->fresh()->provider_payment_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.captured_by_admin', 'subject_id' => $payment->id]);
    }

    public function test_admin_can_refund_a_captured_payment(): void
    {
        $admin = $this->adminUser();
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createPendingPayment($customer, $consultation);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', ['provider_payment_id' => 'pay_web_admin_001'])
            ->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.payments.refund', $payment), [
                'amount_minor' => $payment->total_minor,
                'reason' => 'Administrative refund.',
            ])
            ->assertRedirect();

        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'payment_id' => $payment->id,
            'amount_minor' => $payment->total_minor,
            'reason' => 'Administrative refund.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertSee('Administrative refund.');
    }

    public function test_admin_can_review_and_settle_withdrawals_and_view_earnings(): void
    {
        $admin = $this->adminUser();
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => 'payout-lawyer@example.test']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Payout Counsel']);

        $wallet = $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update([
            'available_minor' => 50000,
            'lifetime_earned_minor' => 50000,
        ]);

        $accountResponse = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payout-accounts', [
                'type' => 'bank',
                'holder_name' => 'Payout Counsel',
                'bank_name' => 'State Bank',
                'account_number' => '12345678901',
                'ifsc' => 'SBIN0001234',
                'is_default' => true,
            ])
            ->assertCreated();
        $account = PayoutAccount::query()->findOrFail($accountResponse->json('data.id'));
        $account->update(['is_verified' => true]);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 30000,
            ])
            ->assertCreated();

        $withdrawal = WithdrawalRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.earnings.index', ['q' => 'Payout Counsel']))
            ->assertOk()
            ->assertSee('Payout Counsel')
            ->assertSee('500.00');

        $this->actingAs($admin)
            ->get(route('admin.withdrawals.index'))
            ->assertOk()
            ->assertSee($withdrawal->public_id);

        $this->actingAs($admin)
            ->post(route('admin.withdrawals.review', $withdrawal), ['decision' => 'approve', 'notes' => 'Verified bank account.'])
            ->assertRedirect();

        $this->assertSame('approved', $withdrawal->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.withdrawals.paid', $withdrawal), ['reference' => 'NEFT-WEB-001'])
            ->assertRedirect();

        $this->assertSame('paid', $withdrawal->fresh()->status);
        $this->assertSame('NEFT-WEB-001', $withdrawal->fresh()->provider_reference);
    }

    public function test_admin_earnings_view_renders_earnings_breakdown(): void
    {
        $admin = $this->adminUser();
        [$customer, $consultation] = $this->createAppointment();
        $profile = $consultation->lawyerProfile;

        $wallet = $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update([
            'available_minor' => 12345,
            'lifetime_earned_minor' => 12345,
        ]);

        PendingEarning::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_id' => $consultation->id,
            'currency' => 'INR',
            'gross_minor' => $consultation->total_minor,
            'net_minor' => 7000,
            'status' => 'pending',
            'available_at' => now()->addDays(7),
        ]);

        $this->createPendingPayment($customer, $consultation);
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$consultation->payments()->firstOrFail()->public_id.'/verify', [
                'provider_payment_id' => 'pay_breakdown_001',
            ])
            ->assertOk();

        $breakdown = $this->app->make(PayoutService::class)->earningsBreakdownForProfile($profile->id);

        $this->actingAs($admin)
            ->get(route('admin.earnings.index', ['q' => $profile->display_name]))
            ->assertOk()
            ->assertSee($profile->display_name)
            ->assertSee('Gross consultation amount')
            ->assertSee('Platform commission')
            ->assertSee('Pending settlement')
            ->assertSee('Disputed / held')
            ->assertSee(number_format($breakdown['gross_minor'] / 100, 2))
            ->assertSee('70.00')
            ->assertSee('123.45');
    }

    public function test_admin_can_view_reconciliations_and_fail_an_approved_withdrawal(): void
    {
        $admin = $this->adminUser();
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => 'payout-fail-lawyer@example.test']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Failed Payout Counsel']);

        $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update([
            'available_minor' => 50000,
            'lifetime_earned_minor' => 50000,
        ]);

        $accountResponse = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payout-accounts', [
                'type' => 'bank',
                'holder_name' => 'Failed Payout Counsel',
                'bank_name' => 'State Bank',
                'account_number' => '22345678901',
                'ifsc' => 'SBIN0001234',
                'is_default' => true,
            ])
            ->assertCreated();
        $account = PayoutAccount::query()->findOrFail($accountResponse->json('data.id'));
        $account->update(['is_verified' => true]);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 30000,
            ])
            ->assertCreated();

        $withdrawal = WithdrawalRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.withdrawals.review', $withdrawal), ['decision' => 'approve', 'notes' => 'Verified for failure-path test.'])
            ->assertRedirect();

        $this->assertSame('approved', $withdrawal->fresh()->status);

        $this->actingAs($admin)
            ->get(route('admin.reconciliations.index'))
            ->assertOk()
            ->assertSee('Payment reconciliation');

        $this->actingAs($admin)
            ->post(route('admin.withdrawals.fail', $withdrawal), ['reason' => 'Bank account rejected the transfer.'])
            ->assertRedirect();

        $this->assertSame('failed', $withdrawal->fresh()->status);
        $this->assertSame('Bank account rejected the transfer.', $withdrawal->fresh()->failure_reason);
    }

    /**
     * @return array{0: User, 1: Consultation}
     */
    private function createAppointment(): array
    {
        $customer = $this->userWithRoles(['customer'], ['email' => 'finance-customer@example.test']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => 'finance-lawyer@example.test']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        $consultation = Consultation::query()->latest('id')->firstOrFail();

        return [$customer, $consultation];
    }

    private function createPendingPayment(User $customer, Consultation $consultation): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        return Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
    }
}
