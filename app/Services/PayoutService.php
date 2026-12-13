<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\LawyerWallet;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\PendingEarning;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayoutService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, PayoutAccount>
     */
    public function accounts(User $user)
    {
        return PayoutAccount::query()
            ->where('lawyer_profile_id', $user->lawyerProfile?->id ?? -1)
            ->latest()
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAccount(User $user, array $data): PayoutAccount
    {
        $profile = $user->lawyerProfile;
        if ($profile === null) {
            throw ApiException::forbidden('Only lawyers may manage payout accounts.');
        }

        return DB::transaction(function () use ($profile, $data): PayoutAccount {
            if ($data['is_default'] ?? false) {
                PayoutAccount::query()->where('lawyer_profile_id', $profile->id)->update(['is_default' => false]);
            }

            return PayoutAccount::query()->create([
                'lawyer_profile_id' => $profile->id,
                'type' => $data['type'],
                'holder_name' => $data['holder_name'],
                'bank_name' => $data['bank_name'] ?? null,
                'account_number_enc' => isset($data['account_number'])
                    ? Crypt::encryptString($data['account_number'])
                    : null,
                'ifsc' => $data['ifsc'] ?? null,
                'upi_id_enc' => isset($data['upi_id'])
                    ? Crypt::encryptString($data['upi_id'])
                    : null,
                'is_default' => $data['is_default'] ?? false,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAccount(User $user, PayoutAccount $account, array $data): PayoutAccount
    {
        $this->assertAccountOwner($user, $account);

        return DB::transaction(function () use ($account, $data): PayoutAccount {
            if ($data['is_default'] ?? false) {
                PayoutAccount::query()->where('lawyer_profile_id', $account->lawyer_profile_id)->update(['is_default' => false]);
            }

            $values = [
                'holder_name' => $data['holder_name'] ?? $account->holder_name,
                'bank_name' => $data['bank_name'] ?? $account->bank_name,
                'ifsc' => $data['ifsc'] ?? $account->ifsc,
                'is_default' => $data['is_default'] ?? $account->is_default,
            ];

            if (isset($data['account_number'])) {
                $values['account_number_enc'] = Crypt::encryptString($data['account_number']);
            }

            if (isset($data['upi_id'])) {
                $values['upi_id_enc'] = Crypt::encryptString($data['upi_id']);
            }

            $account->update($values);

            return $account->fresh();
        });
    }

    public function deleteAccount(User $user, PayoutAccount $account): void
    {
        $this->assertAccountOwner($user, $account);

        if (WithdrawalRequest::query()->where('payout_account_id', $account->id)->whereIn('status', ['requested', 'reviewing', 'approved'])->exists()) {
            throw ApiException::conflict('This account has a pending withdrawal.');
        }

        $account->delete();
    }

    public function wallet(User $user): LawyerWallet
    {
        $profile = $user->lawyerProfile;
        if ($profile === null) {
            throw ApiException::forbidden('Only lawyers may access a wallet.');
        }

        return $this->ledgerService->ensureWallet($profile->id, (string) config('payment.currency', 'INR'));
    }

    /**
     * @return array{
     *     gross_minor: int,
     *     platform_commission_minor: int,
     *     gateway_fee_minor: int,
     *     tax_minor: int,
     *     refunded_minor: int,
     *     deductions_minor: int,
     *     net_earnings_minor: int,
     *     pending_settlement_minor: int,
     *     disputed_held_minor: int,
     *     available_minor: int
     * }
     */
    public function earningsBreakdown(User $user): array
    {
        $profile = $user->lawyerProfile;
        if ($profile === null) {
            throw ApiException::forbidden('Only lawyers may access earnings.');
        }

        return $this->ledgerService->earningsBreakdownForProfile($profile->id);
    }

    /**
     * @return array{
     *     gross_minor: int,
     *     platform_commission_minor: int,
     *     gateway_fee_minor: int,
     *     tax_minor: int,
     *     refunded_minor: int,
     *     deductions_minor: int,
     *     net_earnings_minor: int,
     *     pending_settlement_minor: int,
     *     disputed_held_minor: int,
     *     available_minor: int
     * }
     */
    public function earningsBreakdownForProfile(int $lawyerProfileId): array
    {
        return $this->ledgerService->earningsBreakdownForProfile($lawyerProfileId);
    }

    public function settleMaturedEarnings(): int
    {
        return $this->ledgerService->settleMaturedEarnings();
    }

    /**
     * @return Collection<int, \stdClass>
     */
    public function transactions(User $user)
    {
        $profile = $user->lawyerProfile;
        if ($profile === null) {
            throw ApiException::forbidden('Only lawyers may access wallet transactions.');
        }

        return DB::table('ledger_entries')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->where('ledger_accounts.code', 'lawyer_wallet:'.$profile->id)
            ->orderByDesc('ledger_entries.created_at')
            ->select([
                'ledger_entries.id',
                'ledger_entries.transaction_id',
                'ledger_entries.direction',
                'ledger_entries.amount_minor',
                'ledger_entries.currency',
                'ledger_entries.description',
                'ledger_entries.created_at',
            ])
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestWithdrawal(User $user, array $data): WithdrawalRequest
    {
        $profile = $user->lawyerProfile;
        if ($profile === null) {
            throw ApiException::forbidden('Only lawyers may request withdrawals.');
        }

        $account = PayoutAccount::query()->findOrFail($data['payout_account_id']);
        if ($account->lawyer_profile_id !== $profile->id) {
            throw ApiException::forbidden('This payout account does not belong to you.');
        }

        if (! $account->is_verified) {
            throw ApiException::badRequest('The payout account must be verified before withdrawals.', 'PAYOUT_ACCOUNT_UNVERIFIED');
        }

        $currency = (string) config('payment.currency', 'INR');
        $this->ledgerService->ensureWallet($profile->id, $currency);
        $amount = (int) $data['amount_minor'];
        $minimum = $this->ledgerService->settingInt('payout.min_withdrawal_minor', (int) config('payment.min_withdrawal_minor', 10000));
        $maximum = $this->ledgerService->settingInt('payout.max_withdrawal_minor', (int) config('payment.max_withdrawal_minor', 100000000));

        if ($amount < $minimum) {
            throw ApiException::badRequest('The withdrawal amount is below the minimum.', 'WITHDRAWAL_BELOW_MINIMUM');
        }

        if ($amount > $maximum) {
            throw ApiException::badRequest('The withdrawal amount exceeds the maximum.', 'WITHDRAWAL_ABOVE_MAXIMUM');
        }

        $feeBps = $this->ledgerService->settingInt('payout.withdrawal_fee_bps', (int) config('payment.withdrawal_fee_bps', 0));
        $fee = max(0, (int) round($amount * $feeBps / 10000));
        $net = $amount - $fee;

        if ($net <= 0) {
            throw ApiException::badRequest('The withdrawal fee exceeds the requested amount.', 'WITHDRAWAL_FEE_INVALID');
        }

        $this->assertNoBlockingDisputes($profile->id);

        if (PendingEarning::query()->where('lawyer_profile_id', $profile->id)->where('status', 'pending')->exists()) {
            throw ApiException::conflict('Withdrawals are blocked while earnings are unsettled.', 'PENDING_EARNINGS');
        }

        return DB::transaction(function () use ($profile, $account, $amount, $fee, $net, $currency, $user): WithdrawalRequest {
            $withdrawal = WithdrawalRequest::query()->create([
                'public_id' => (string) Str::ulid(),
                'lawyer_profile_id' => $profile->id,
                'payout_account_id' => $account->id,
                'amount_minor' => $amount,
                'fee_minor' => $fee,
                'net_minor' => $net,
                'currency' => $currency,
                'status' => 'requested',
                'requested_at' => now(),
                'metadata' => [],
            ]);

            $this->ledgerService->debitWalletForWithdrawal($withdrawal);
            $this->recordWithdrawalActivity($profile->id, $withdrawal, $user, 'withdrawal.requested', 'withdrawal.requested', 'Withdrawal requested', 'Your withdrawal request has been received.');

            return $withdrawal->fresh();
        });
    }

    public function cancelWithdrawal(User $user, WithdrawalRequest $withdrawal): WithdrawalRequest
    {
        $profile = $user->lawyerProfile;
        if ($profile === null || $withdrawal->lawyer_profile_id !== $profile->id) {
            throw ApiException::forbidden();
        }

        if ($withdrawal->status !== 'requested') {
            throw ApiException::conflict('Only requested withdrawals can be cancelled.');
        }

        DB::transaction(function () use ($withdrawal, $user): void {
            $this->ledgerService->releaseWithdrawalHold($withdrawal);
            $withdrawal->update(['status' => 'rejected', 'failure_reason' => 'cancelled_by_lawyer']);
            $this->recordWithdrawalActivity($withdrawal->lawyer_profile_id, $withdrawal->fresh(), $user, 'withdrawal.cancelled', 'withdrawal.cancelled', 'Withdrawal cancelled', 'Your withdrawal request was cancelled.');
        });

        return $withdrawal->fresh();
    }

    public function reviewWithdrawal(User $reviewer, WithdrawalRequest $withdrawal, string $decision, ?string $notes): WithdrawalRequest
    {
        if (! $reviewer->hasAnyRole(['admin', 'finance'])) {
            throw ApiException::forbidden();
        }

        if (! in_array($withdrawal->status, ['requested', 'reviewing'], true)) {
            throw ApiException::conflict('This withdrawal cannot be reviewed.');
        }

        DB::transaction(function () use ($withdrawal, $decision, $reviewer, $notes): void {
            if ($decision !== 'approve') {
                $this->ledgerService->releaseWithdrawalHold($withdrawal);
            }

            $withdrawal->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'failure_reason' => $decision === 'approve' ? null : $notes,
            ]);

            $status = $decision === 'approve' ? 'approved' : 'rejected';
            $this->recordWithdrawalActivity(
                $withdrawal->lawyer_profile_id,
                $withdrawal->fresh(),
                $reviewer,
                'withdrawal.'.$status,
                'withdrawal.'.$status,
                'Withdrawal '.$status,
                'Your withdrawal request was '.$status.'.',
            );
        });

        return $withdrawal->fresh();
    }

    public function markPaid(User $reviewer, WithdrawalRequest $withdrawal, ?string $reference): WithdrawalRequest
    {
        if (! $reviewer->hasAnyRole(['admin', 'finance'])) {
            throw ApiException::forbidden();
        }

        if ($withdrawal->status !== 'approved') {
            throw ApiException::conflict('Only approved withdrawals can be marked as paid.', 'WITHDRAWAL_NOT_APPROVED');
        }

        return DB::transaction(function () use ($withdrawal, $reviewer, $reference): WithdrawalRequest {
            $this->ledgerService->clearWithdrawalHold($withdrawal);

            $withdrawal->update([
                'status' => 'paid',
                'paid_at' => now(),
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $withdrawal->reviewed_at ?? now(),
                'provider_reference' => $reference,
            ]);

            $this->recordWithdrawalActivity($withdrawal->lawyer_profile_id, $withdrawal->fresh(), $reviewer, 'withdrawal.paid', 'withdrawal.paid', 'Withdrawal paid', 'Your withdrawal has been paid.');

            return $withdrawal->fresh();
        });
    }

    public function failWithdrawal(User $reviewer, WithdrawalRequest $withdrawal, string $reason): WithdrawalRequest
    {
        if (! $reviewer->hasAnyRole(['admin', 'finance'])) {
            throw ApiException::forbidden();
        }

        if ($withdrawal->status !== 'approved') {
            throw ApiException::conflict('Only approved withdrawals can be marked as failed.', 'WITHDRAWAL_NOT_APPROVED');
        }

        DB::transaction(function () use ($withdrawal, $reviewer, $reason): void {
            $this->ledgerService->releaseWithdrawalHold($withdrawal);

            $withdrawal->update([
                'status' => 'failed',
                'failure_reason' => $reason,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $this->recordWithdrawalActivity($withdrawal->lawyer_profile_id, $withdrawal->fresh(), $reviewer, 'withdrawal.failed', 'withdrawal.failed', 'Withdrawal failed', 'Your withdrawal could not be paid. The funds are available again.');
        });

        return $withdrawal->fresh();
    }

    private function assertNoBlockingDisputes(int $lawyerProfileId): void
    {
        $hasOpenDispute = Dispute::query()
            ->whereHas('consultation', fn ($query) => $query->where('lawyer_profile_id', $lawyerProfileId))
            ->whereIn('status', ['open', 'investigating'])
            ->exists();

        $hasChargeback = Payment::query()
            ->whereHas('consultation', fn ($query) => $query->where('lawyer_profile_id', $lawyerProfileId))
            ->where('status', 'chargeback')
            ->exists();

        $hasDisputedConsultation = Consultation::query()
            ->where('lawyer_profile_id', $lawyerProfileId)
            ->where('status', 'disputed')
            ->exists();

        if ($hasOpenDispute || $hasChargeback || $hasDisputedConsultation) {
            throw ApiException::conflict('Withdrawals are blocked while disputes or chargebacks are open.', 'WITHDRAWAL_DISPUTE_BLOCK');
        }
    }

    private function recordWithdrawalActivity(
        int $lawyerProfileId,
        WithdrawalRequest $withdrawal,
        User $actor,
        string $auditAction,
        string $notificationEvent,
        string $title,
        string $body,
    ): void {
        $this->auditService->record(
            $auditAction,
            WithdrawalRequest::class,
            $withdrawal->id,
            ['status' => 'requested', 'amount_minor' => (int) $withdrawal->amount_minor],
            [
                'status' => $withdrawal->status,
                'amount_minor' => (int) $withdrawal->amount_minor,
                'fee_minor' => (int) $withdrawal->fee_minor,
                'net_minor' => (int) $withdrawal->net_minor,
            ],
            $actor,
        );

        $lawyer = User::query()->find($this->lawyerUserId($lawyerProfileId));

        if ($lawyer !== null) {
            $this->notificationService->notify($lawyer, $notificationEvent, $title, $body, [
                'withdrawal_public_id' => $withdrawal->public_id,
                'status' => $withdrawal->status,
            ]);
        }
    }

    private function lawyerUserId(int $lawyerProfileId): int
    {
        return (int) DB::table('lawyer_profiles')->where('id', $lawyerProfileId)->value('user_id');
    }

    private function assertAccountOwner(User $user, PayoutAccount $account): void
    {
        if ($user->lawyerProfile?->id !== $account->lawyer_profile_id) {
            throw ApiException::forbidden();
        }
    }
}
