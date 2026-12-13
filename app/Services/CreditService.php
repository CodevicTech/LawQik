<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\AiUsageLog;
use App\Models\CreditTransaction;
use App\Models\CustomerCreditAccount;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CreditService
{
    public function account(User $user): CustomerCreditAccount
    {
        return CustomerCreditAccount::query()->firstOrCreate(['user_id' => $user->id]);
    }

    public function balance(User $user): int
    {
        return (int) $this->account($user)->balance;
    }

    public function history(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return CreditTransaction::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Credits are non-withdrawable service credits. They are never posted to
     * a lawyer wallet and can only be consumed by AI features.
     */
    public function grant(
        User $user,
        int $credits,
        string $reason,
        ?string $idempotencyKey = null,
        array $metadata = [],
        ?Payment $payment = null,
        ?ServiceOrder $serviceOrder = null,
        string $type = CreditTransaction::TYPE_GRANT,
    ): CreditTransaction {
        return $this->apply($user, $credits, $type, $reason, $idempotencyKey, $metadata, $payment, $serviceOrder);
    }

    public function debit(
        User $user,
        int $credits,
        string $reason,
        ?string $idempotencyKey = null,
        array $metadata = [],
    ): CreditTransaction {
        return $this->apply($user, $credits, CreditTransaction::TYPE_DEBIT, $reason, $idempotencyKey, $metadata);
    }

    /**
     * Debit exactly once per successful AI request, after the provider has
     * returned a usable answer. Free questions consume no credits.
     */
    public function debitAfterSuccess(User $user, string $idempotencyKey, array $metadata = []): ?CreditTransaction
    {
        if ($this->freeRemaining($user) > 0) {
            return null;
        }

        return $this->debit($user, 1, 'AI question', $idempotencyKey, $metadata);
    }

    public function freeRemaining(User $user): int
    {
        $free = max(0, $this->settingInt('ai.free_questions', (int) config('ai.free_questions', 3)));
        $used = (int) AiUsageLog::query()
            ->where('user_id', $user->id)
            ->where('status', AiUsageLog::STATUS_SUCCESS)
            ->count();

        return max(0, $free - $used);
    }

    public function settingInt(string $key, int $default): int
    {
        $value = SystemSetting::query()->where('key', $key)->value('value');

        if ($value === null || $value === '') {
            return $default;
        }

        if (is_array($value)) {
            return (int) ($value['value'] ?? $default);
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function apply(
        User $user,
        int $credits,
        string $type,
        string $reason,
        ?string $idempotencyKey,
        array $metadata,
        ?Payment $payment = null,
        ?ServiceOrder $serviceOrder = null,
    ): CreditTransaction {
        if ($credits <= 0) {
            throw ApiException::badRequest('Credit amounts must be positive.', 'INVALID_CREDIT_AMOUNT');
        }

        return DB::transaction(function () use ($user, $credits, $type, $reason, $idempotencyKey, $metadata, $payment, $serviceOrder): CreditTransaction {
            if ($idempotencyKey !== null) {
                $existing = CreditTransaction::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $accountModel = CustomerCreditAccount::query()->firstOrCreate(['user_id' => $user->id]);
            $account = CustomerCreditAccount::query()
                ->whereKey($accountModel->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = CreditTransaction::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $crediting = in_array($type, [
                CreditTransaction::TYPE_PURCHASE,
                CreditTransaction::TYPE_GRANT,
                CreditTransaction::TYPE_REFUND,
            ], true);

            $balance = (int) $account->balance + ($crediting ? $credits : -$credits);

            if ($balance < 0) {
                throw ApiException::conflict('Insufficient AI credits.', 'INSUFFICIENT_CREDITS');
            }

            $account->update([
                'balance' => $balance,
                'lifetime_purchased' => (int) $account->lifetime_purchased + ($type === CreditTransaction::TYPE_PURCHASE ? $credits : 0),
                'lifetime_granted' => (int) $account->lifetime_granted + ($type === CreditTransaction::TYPE_GRANT ? $credits : 0),
                'version' => (int) $account->version + 1,
            ]);

            return CreditTransaction::query()->create([
                'account_id' => $account->id,
                'user_id' => $user->id,
                'type' => $type,
                'credits' => $credits,
                'balance_after' => $balance,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payment_id' => $payment?->id,
                'service_order_id' => $serviceOrder?->id,
                'metadata' => $metadata,
            ]);
        });
    }
}
