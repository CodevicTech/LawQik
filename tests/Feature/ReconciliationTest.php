<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\ReconciliationRecord;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_reconciliation_detects_a_missing_invoice_and_is_idempotent(): void
    {
        [$customer, $consultation] = $this->createAppointment();
        $payment = $this->capturePayment($customer, $consultation);
        $period = now()->toDateString();

        $this->artisan('payments:reconcile', ['--period' => $period])->assertSuccessful();

        $record = ReconciliationRecord::query()->where('period', $period)->where('provider', 'manual')->firstOrFail();
        $this->assertFalse($record->has_discrepancy);
        $this->assertSame(1, $record->expected_count);
        $this->assertSame($payment->total_minor, $record->actual_amount_minor);

        DB::table('invoices')->where('consultation_id', $consultation->id)->delete();

        $this->artisan('payments:reconcile', ['--period' => $period])->assertSuccessful();

        $this->assertSame(1, ReconciliationRecord::query()->where('period', $period)->where('provider', 'manual')->count());
        $record->refresh();
        $this->assertTrue($record->has_discrepancy);
        $this->assertContains('invoice_count_mismatch', $record->discrepancies);
        $this->assertContains('invoice_amount_mismatch', $record->discrepancies);
    }

    public function test_reconciliation_detects_unposted_paid_withdrawals(): void
    {
        $lawyer = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'reconcile-lawyer-'.Str::lower(Str::random(8)).'@example.test',
        ]);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Reconcile Counsel']);
        $account = PayoutAccount::query()->create([
            'lawyer_profile_id' => $profile->id,
            'type' => 'bank',
            'holder_name' => $lawyer->name,
            'bank_name' => 'Test Bank',
            'ifsc' => 'TEST0004321',
            'is_verified' => true,
            'is_default' => true,
        ]);

        WithdrawalRequest::query()->create([
            'public_id' => (string) Str::ulid(),
            'lawyer_profile_id' => $profile->id,
            'payout_account_id' => $account->id,
            'amount_minor' => 20000,
            'fee_minor' => 0,
            'net_minor' => 20000,
            'currency' => 'INR',
            'status' => 'paid',
            'requested_at' => now(),
            'paid_at' => now(),
            'metadata' => [],
        ]);

        $period = now()->toDateString();
        $this->artisan('payments:reconcile', ['--period' => $period])->assertSuccessful();

        $record = ReconciliationRecord::query()->where('period', $period)->where('provider', 'payout')->firstOrFail();
        $this->assertTrue($record->has_discrepancy);
        $this->assertSame(1, $record->expected_count);
        $this->assertSame(0, $record->actual_count);
        $this->assertContains('withdrawal_count_mismatch', $record->discrepancies);
    }

    /**
     * @return array{0: User, 1: Consultation}
     */
    private function createAppointment(): array
    {
        $customer = $this->userWithRoles(['customer'], [
            'email' => 'reconcile-customer-'.Str::lower(Str::random(8)).'@example.test',
        ]);
        $lawyer = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'reconcile-appointment-lawyer-'.Str::lower(Str::random(8)).'@example.test',
        ]);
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

        return [$customer, Consultation::query()->latest('id')->firstOrFail()];
    }

    private function capturePayment(User $customer, Consultation $consultation): Payment
    {
        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_reconcile_'.Str::lower(Str::random(8)),
            ])
            ->assertOk();

        return $payment->fresh();
    }
}
