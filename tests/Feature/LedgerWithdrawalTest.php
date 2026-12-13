<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\LawyerProfile;
use App\Models\LawyerWallet;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\PendingEarning;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use App\Services\PayoutService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LedgerWithdrawalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_financial_records_reject_updates_and_deletes(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $this->createCapturedPayment($customer, $consultation);

        DB::table('webhook_events')->insert([
            'provider' => 'manual',
            'event_id' => 'evt_ledger_immutable',
            'event_type' => 'payment.captured',
            'payload' => '{}',
            'signature_valid' => true,
            'status' => 'pending',
            'attempts' => 0,
            'received_at' => now(),
        ]);
        DB::table('audit_logs')->insert([
            'actor_type' => 'system',
            'action' => 'test.immutable',
            'created_at' => now(),
        ]);
        DB::table('consultation_events')->insert([
            'consultation_id' => $consultation->id,
            'actor_type' => 'system',
            'event_type' => 'test.immutable',
            'created_at' => now(),
        ]);

        foreach (['ledger_entries', 'payment_transactions', 'webhook_events', 'audit_logs', 'consultation_events'] as $table) {
            $id = (int) DB::table($table)->value('id');

            $this->assertImmutabilityViolation(fn () => DB::table($table)->where('id', $id)->update(['id' => $id + 1000000]));
            $this->assertImmutabilityViolation(fn () => DB::table($table)->where('id', $id)->delete());
        }
    }

    public function test_withdrawal_overdraw_is_rejected_when_two_requests_race_for_the_same_balance(): void
    {
        [$lawyer, $profile, $wallet, $account] = $this->lawyerWithWallet(50000);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 30000,
            ])
            ->assertCreated();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 30000,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_WALLET_BALANCE');

        $this->assertSame(20000, (int) $wallet->fresh()->available_minor);
        $this->assertSame(30000, (int) $wallet->fresh()->pending_minor);
        $this->assertSame(1, WithdrawalRequest::query()->count());
    }

    public function test_nonzero_withdrawal_fee_leaves_full_debit_and_net_hold(): void
    {
        config(['payment.withdrawal_fee_bps' => 500]);
        [$lawyer, $profile, $wallet, $account] = $this->lawyerWithWallet(50000);

        $response = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 20000,
            ])
            ->assertCreated();

        $this->assertSame(1000, (int) $response->json('data.fee_minor'));
        $this->assertSame(19000, (int) $response->json('data.net_minor'));
        $this->assertSame(30000, (int) $wallet->fresh()->available_minor);
        $this->assertSame(19000, (int) $wallet->fresh()->pending_minor);

        $withdrawalId = (int) WithdrawalRequest::query()->latest('id')->value('id');

        $this->assertDatabaseHas('ledger_entries', [
            'withdrawal_id' => $withdrawalId,
            'direction' => 'credit',
            'amount_minor' => 1000,
            'ledger_account_id' => LedgerAccount::query()->where('code', 'platform_commission')->value('id'),
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'withdrawal_id' => $withdrawalId,
            'direction' => 'debit',
            'amount_minor' => 20000,
            'ledger_account_id' => LedgerAccount::query()->where('code', 'lawyer_wallet:'.$profile->id)->value('id'),
        ]);
    }

    public function test_unverified_payout_account_cannot_withdraw(): void
    {
        [$lawyer, $profile, $wallet, $account] = $this->lawyerWithWallet(50000);
        $account->update(['is_verified' => false]);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 20000,
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYOUT_ACCOUNT_UNVERIFIED');

        $this->assertSame(50000, (int) $wallet->fresh()->available_minor);
    }

    public function test_open_dispute_blocks_withdrawal(): void
    {
        [$lawyer, $profile, $wallet, $account] = $this->lawyerWithWallet(50000);
        [$customer, $consultation] = $this->createAppointment($profile);

        Dispute::query()->create([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => $consultation->id,
            'opened_by' => $customer->id,
            'reason' => 'Service quality disputed.',
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/withdrawals', [
                'payout_account_id' => $account->id,
                'amount_minor' => 20000,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'WITHDRAWAL_DISPUTE_BLOCK');
    }

    public function test_settlement_releases_only_matured_pending_earnings(): void
    {
        config(['payment.earnings_settlement_days' => 7]);
        [$lawyer, $profile, $wallet, $account] = $this->lawyerWithWallet(1000);

        $matured = PendingEarning::query()->create([
            'lawyer_profile_id' => $profile->id,
            'currency' => 'INR',
            'net_minor' => 5000,
            'status' => 'pending',
            'available_at' => now()->subDay(),
        ]);
        $future = PendingEarning::query()->create([
            'lawyer_profile_id' => $profile->id,
            'currency' => 'INR',
            'net_minor' => 7000,
            'status' => 'pending',
            'available_at' => now()->addDay(),
        ]);

        $this->assertSame(1, $this->app->make(PayoutService::class)->settleMaturedEarnings());
        $this->assertSame(6000, (int) $wallet->fresh()->available_minor);
        $this->assertSame('settled', $matured->fresh()->status);
        $this->assertSame('pending', $future->fresh()->status);
    }

    public function test_capture_posts_gateway_fee_and_refund_reverses_commission_and_payable(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->createCapturedPayment($customer, $consultation, ['gateway_fee_minor' => 500]);
        $commission = (int) $consultation->platform_commission_minor;
        $payout = (int) $payment->amount_minor - $commission;

        $this->assertDatabaseHas('ledger_entries', [
            'payment_id' => $payment->id,
            'ledger_account_id' => LedgerAccount::query()->where('code', 'gateway_fee')->value('id'),
            'direction' => 'credit',
            'amount_minor' => 500,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'payment_id' => $payment->id,
            'ledger_account_id' => LedgerAccount::query()->where('code', 'platform_commission')->value('id'),
            'direction' => 'credit',
            'amount_minor' => $commission - 500,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/refunds', [
                'payment_id' => $payment->id,
                'amount_minor' => $payment->total_minor,
                'reason' => 'Full refund for ledger test.',
            ])
            ->assertCreated();

        foreach ([
            ['platform_commission', $commission - 500],
            ['platform_payable_lawyer', $payout],
            ['gateway_fee', 500],
        ] as [$code, $amount]) {
            $this->assertDatabaseHas('ledger_entries', [
                'payment_id' => $payment->id,
                'ledger_account_id' => LedgerAccount::query()->where('code', $code)->value('id'),
                'direction' => 'debit',
                'amount_minor' => $amount,
            ]);
        }
    }

    private function assertImmutabilityViolation(callable $operation): void
    {
        try {
            DB::transaction($operation);
            $this->fail('Expected an immutability constraint violation.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
    }

    /**
     * @return array{0: User, 1: LawyerProfile, 2: LawyerWallet, 3: PayoutAccount}
     */
    private function lawyerWithWallet(int $availableMinor): array
    {
        $lawyer = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'ledger-lawyer-'.Str::lower(Str::random(8)).'@example.test',
        ]);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Ledger Counsel '.Str::random(4)]);
        $wallet = $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update([
            'available_minor' => $availableMinor,
            'lifetime_earned_minor' => $availableMinor,
        ]);
        $account = PayoutAccount::query()->create([
            'lawyer_profile_id' => $profile->id,
            'type' => 'bank',
            'holder_name' => $lawyer->name,
            'bank_name' => 'Test Bank',
            'ifsc' => 'TEST0001234',
            'is_verified' => true,
            'is_default' => true,
        ]);

        return [$lawyer, $profile, $wallet, $account];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function createCapturedPayment(User $customer, Consultation $consultation, array $metadata = []): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        if ($metadata !== []) {
            $payment->update(['metadata' => array_merge($payment->metadata ?? [], $metadata)]);
        }

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_ledger_'.Str::lower(Str::random(8)),
            ])
            ->assertOk();

        return $payment->fresh();
    }

    /**
     * @return array{0: User, 1: Consultation}
     */
    private function createAppointment(?LawyerProfile $profile = null): array
    {
        $customer = $this->userWithRoles(['customer'], [
            'email' => 'ledger-customer-'.Str::lower(Str::random(8)).'@example.test',
        ]);
        $profile ??= $this->lawyerProfile($this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'ledger-appointment-lawyer-'.Str::lower(Str::random(8)).'@example.test',
        ]));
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

        return [$customer, Consultation::query()->latest('id')->firstOrFail()];
    }
}
