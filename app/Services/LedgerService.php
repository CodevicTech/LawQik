<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\LawyerWallet;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\PendingEarning;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\SystemSetting;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    public function postCapture(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $transactionId = $this->transactionId('capture:payment:'.$lockedPayment->id);

            if ($this->alreadyPosted($transactionId)) {
                return;
            }

            $commission = $lockedPayment->consultation_id !== null
                ? (int) ($lockedPayment->consultation->platform_commission_minor ?? 0)
                : (int) ($lockedPayment->serviceOrder->platform_commission_minor ?? 0);

            if ($commission === 0) {
                $snapshot = $lockedPayment->consultation_id !== null
                    ? ($lockedPayment->consultation->price_snapshot ?? [])
                    : ($lockedPayment->serviceOrder->price_snapshot ?? []);

                $commission = (int) data_get($snapshot, 'rules.commission_minor', data_get($snapshot, 'commission_minor', 0));
            }

            $sponsored = $lockedPayment->consultation_id ? (int) $lockedPayment->discount_minor : 0;
            if ($sponsored > 0) {
                LedgerAccount::firstOrCreate(['code' => 'consultation_discounts'], ['name' => 'Consultation discounts', 'type' => 'expense', 'owner_type' => 'platform', 'currency' => $lockedPayment->currency, 'is_active' => true]);
            }
            $gatewayFee = $lockedPayment->total_minor === 0 ? 0 : min($commission, $this->gatewayFeeMinor($lockedPayment));
            $netCommission = max(0, $commission - $gatewayFee);
            $payout = max(0, (int) $lockedPayment->amount_minor + $sponsored - $commission);

            $entries = $this->entries([
                ['consultation_discounts', 'debit', $sponsored],
                ['customer_receivable', 'debit', (int) $lockedPayment->total_minor],
                ['tax_payable', 'credit', (int) $lockedPayment->tax_minor],
                ['platform_commission', 'credit', $netCommission],
                ['gateway_fee', 'credit', $gatewayFee],
                ['platform_payable_lawyer', 'credit', $payout],
            ], $transactionId, [
                'consultation_id' => $lockedPayment->consultation_id,
                'service_order_id' => $lockedPayment->service_order_id,
                'payment_id' => $lockedPayment->id,
                'description' => 'Payment captured',
                'metadata' => [
                    'payment_public_id' => $lockedPayment->public_id,
                    'gateway_fee_minor' => $gatewayFee,
                    'commission_minor' => $netCommission,
                ],
            ]);

            $this->insertEntries($entries);
        });
    }

    public function postRefund(Refund $refund): void
    {
        DB::transaction(function () use ($refund): void {
            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($lockedRefund->payment_id)->firstOrFail();
            $captureTransactionId = $this->transactionId('capture:payment:'.$payment->id);

            $captured = DB::table('ledger_entries')
                ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
                ->where('ledger_entries.transaction_id', $captureTransactionId)
                ->select('ledger_accounts.code', 'ledger_entries.amount_minor')
                ->get();

            $originalCommission = (int) $captured->where('code', 'platform_commission')->sum('amount_minor');
            $originalGatewayFee = (int) $captured->where('code', 'gateway_fee')->sum('amount_minor');
            $originalPayout = (int) $captured->where('code', 'platform_payable_lawyer')->sum('amount_minor');

            $taxReversal = (int) round((int) $lockedRefund->amount_minor * (int) $payment->tax_minor / max(1, (int) $payment->total_minor));
            $netRefund = max(0, (int) $lockedRefund->amount_minor - $taxReversal);
            $commissionReversal = min($originalCommission, (int) round($netRefund * $originalCommission / max(1, (int) $payment->amount_minor)));
            $gatewayFeeReversal = min($originalGatewayFee, (int) round($netRefund * $originalGatewayFee / max(1, (int) $payment->amount_minor)));
            $payoutReversal = max(0, $netRefund - $commissionReversal - $gatewayFeeReversal);

            $attributes = [
                'consultation_id' => $lockedRefund->consultation_id,
                'service_order_id' => $lockedRefund->service_order_id,
                'payment_id' => $lockedRefund->payment_id,
                'refund_id' => $lockedRefund->id,
                'description' => 'Refund completed',
                'metadata' => ['refund_public_id' => $lockedRefund->public_id],
            ];

            $this->insertEntries($this->entries([
                ['refund_expense', 'debit', (int) $lockedRefund->amount_minor],
                ['customer_receivable', 'credit', (int) $lockedRefund->amount_minor],
            ], $this->transactionId('refund:'.$lockedRefund->id.':customer'), $attributes));

            $this->insertReversal('commission', $originalCommission > 0 ? 'platform_commission' : null, $commissionReversal, $lockedRefund, $attributes);
            $this->insertReversal('payout', $originalPayout > 0 ? 'platform_payable_lawyer' : null, $payoutReversal, $lockedRefund, $attributes);
            $this->insertReversal('gateway_fee', $originalGatewayFee > 0 ? 'gateway_fee' : null, $gatewayFeeReversal, $lockedRefund, $attributes);
        });
    }

    public function creditLawyer(Consultation $consultation, int $amountMinor): void
    {
        if ($amountMinor <= 0 || $consultation->lawyer_profile_id === null) {
            return;
        }

        $payment = Payment::query()->where('consultation_id', $consultation->id)->latest('id')->first();
        $fee = $payment === null ? 0 : min((int) $consultation->platform_commission_minor, $this->gatewayFeeMinor($payment));
        $settlementDays = $this->settlementDays();

        DB::transaction(function () use ($consultation, $amountMinor, $fee, $settlementDays): void {
            $this->ensureWallet($consultation->lawyer_profile_id, $consultation->currency);

            $earning = PendingEarning::query()->create([
                'lawyer_profile_id' => $consultation->lawyer_profile_id,
                'consultation_id' => $consultation->id,
                'currency' => $consultation->currency,
                'gross_minor' => (int) $consultation->total_minor,
                'commission_minor' => max(0, (int) $consultation->platform_commission_minor - $fee),
                'gateway_fee_minor' => $fee,
                'tax_minor' => (int) $consultation->tax_minor,
                'net_minor' => $amountMinor,
                'status' => 'pending',
                'available_at' => now()->addDays($settlementDays),
            ]);

            $this->settleEarning($earning);
        });
    }

    public function creditLawyerForServiceOrder(ServiceOrder $serviceOrder, int $lawyerProfileId, int $amountMinor): void
    {
        if ($amountMinor <= 0) {
            return;
        }

        $payment = Payment::query()->where('service_order_id', $serviceOrder->id)->latest('id')->first();
        $fee = $payment === null ? 0 : min((int) $serviceOrder->platform_commission_minor, $this->gatewayFeeMinor($payment));
        $settlementDays = $this->settlementDays();

        DB::transaction(function () use ($serviceOrder, $lawyerProfileId, $amountMinor, $fee, $settlementDays): void {
            $this->ensureWallet($lawyerProfileId, $serviceOrder->currency);

            $earning = PendingEarning::query()->firstOrCreate(
                ['service_order_id' => $serviceOrder->id],
                [
                    'lawyer_profile_id' => $lawyerProfileId,
                    'currency' => $serviceOrder->currency,
                    'gross_minor' => (int) $serviceOrder->total_minor,
                    'commission_minor' => max(0, (int) $serviceOrder->platform_commission_minor - $fee),
                    'gateway_fee_minor' => $fee,
                    'tax_minor' => (int) $serviceOrder->tax_minor,
                    'net_minor' => $amountMinor,
                    'status' => 'pending',
                    'available_at' => now()->addDays($settlementDays),
                ],
            );

            $this->settleEarning($earning);
        });
    }

    public function settleMaturedEarnings(): int
    {
        $settled = 0;

        DB::transaction(function () use (&$settled): void {
            $earnings = PendingEarning::query()
                ->where('status', 'pending')
                ->where('available_at', '<=', now())
                ->orderBy('available_at')
                ->lockForUpdate()
                ->get();

            foreach ($earnings as $earning) {
                if ($this->settleEarning($earning)) {
                    $settled++;
                }
            }
        });

        return $settled;
    }

    public function debitWalletForWithdrawal(WithdrawalRequest $withdrawal): void
    {
        DB::transaction(function () use ($withdrawal): void {
            $lockedWithdrawal = WithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $transactionId = $this->transactionId('withdrawal:'.$lockedWithdrawal->id.':debit');

            if ($this->alreadyPosted($transactionId)) {
                return;
            }

            $wallet = $this->lockWallet($lockedWithdrawal->lawyer_profile_id);
            $walletAccount = $this->lawyerWalletAccount($lockedWithdrawal->lawyer_profile_id, $lockedWithdrawal->currency);
            $amount = (int) $lockedWithdrawal->amount_minor;
            $fee = (int) $lockedWithdrawal->fee_minor;
            $net = (int) $lockedWithdrawal->net_minor;

            if ($wallet->available_minor < $amount) {
                throw ApiException::conflict('Insufficient wallet balance.', 'INSUFFICIENT_WALLET_BALANCE');
            }

            $entries = $this->entries([
                [$walletAccount->id, 'debit', $amount],
                ['platform_commission', 'credit', $fee],
                ['platform_payable_lawyer', 'credit', $net],
            ], $transactionId, [
                'currency' => $lockedWithdrawal->currency,
                'withdrawal_id' => $lockedWithdrawal->id,
                'description' => 'Withdrawal debit',
                'metadata' => ['withdrawal_public_id' => $lockedWithdrawal->public_id],
            ]);

            $this->insertEntries($entries);

            if (! $this->updateWallet($wallet, [
                'available_minor' => $wallet->available_minor - $amount,
                'pending_minor' => $wallet->pending_minor + $net,
            ])) {
                throw ApiException::conflict('The wallet balance changed during withdrawal request.', 'WALLET_VERSION_CONFLICT');
            }
        });
    }

    public function releaseWithdrawalHold(WithdrawalRequest $withdrawal): void
    {
        DB::transaction(function () use ($withdrawal): void {
            $lockedWithdrawal = WithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $transactionId = $this->transactionId('withdrawal:'.$lockedWithdrawal->id.':release');

            if ($this->alreadyPosted($transactionId)) {
                return;
            }

            $wallet = $this->lockWallet($lockedWithdrawal->lawyer_profile_id);
            $walletAccount = $this->lawyerWalletAccount($lockedWithdrawal->lawyer_profile_id, $lockedWithdrawal->currency);
            $amount = (int) $lockedWithdrawal->amount_minor;
            $fee = (int) $lockedWithdrawal->fee_minor;
            $net = (int) $lockedWithdrawal->net_minor;
            $held = min($wallet->pending_minor, $net);

            $entries = $this->entries([
                [$walletAccount->id, 'credit', $amount],
                ['platform_payable_lawyer', 'debit', $net],
                ['platform_commission', 'debit', $fee],
            ], $transactionId, [
                'currency' => $lockedWithdrawal->currency,
                'withdrawal_id' => $lockedWithdrawal->id,
                'description' => 'Withdrawal released',
                'metadata' => [
                    'withdrawal_public_id' => $lockedWithdrawal->public_id,
                    'held_minor' => $held,
                ],
            ]);

            $this->insertEntries($entries);

            if (! $this->updateWallet($wallet, [
                'available_minor' => $wallet->available_minor + $amount,
                'pending_minor' => $wallet->pending_minor - $held,
            ])) {
                throw ApiException::conflict('The wallet balance changed during withdrawal release.', 'WALLET_VERSION_CONFLICT');
            }
        });
    }

    public function clearWithdrawalHold(WithdrawalRequest $withdrawal): void
    {
        DB::transaction(function () use ($withdrawal): void {
            $lockedWithdrawal = WithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $transactionId = $this->transactionId('withdrawal:'.$lockedWithdrawal->id.':paid');

            if ($this->alreadyPosted($transactionId)) {
                return;
            }

            $wallet = $this->lockWallet($lockedWithdrawal->lawyer_profile_id);
            $held = min($wallet->pending_minor, (int) $lockedWithdrawal->net_minor);

            if (! $this->updateWallet($wallet, ['pending_minor' => $wallet->pending_minor - $held])) {
                throw ApiException::conflict('The wallet balance changed while settling withdrawal.', 'WALLET_VERSION_CONFLICT');
            }
        });
    }

    public function ensureWallet(int $lawyerProfileId, string $currency): LawyerWallet
    {
        return LawyerWallet::query()->firstOrCreate(
            ['lawyer_profile_id' => $lawyerProfileId],
            [
                'currency' => $currency,
                'available_minor' => 0,
                'pending_minor' => 0,
                'lifetime_earned_minor' => 0,
            ],
        );
    }

    public function settingInt(string $key, int $fallback): int
    {
        $setting = SystemSetting::query()->where('key', $key)->first();
        $value = $setting?->value;

        if (is_array($value)) {
            $value = $value['value'] ?? $value['minor'] ?? $value['bps'] ?? reset($value);
        }

        return is_numeric($value) ? (int) $value : $fallback;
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
        $gross = (int) DB::table('payments')
            ->join('consultations', 'consultations.id', '=', 'payments.consultation_id')
            ->where('consultations.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('payments.status', ['captured', 'partially_refunded', 'refunded', 'chargeback'])
            ->sum('payments.total_minor');

        $tax = (int) DB::table('payments')
            ->join('consultations', 'consultations.id', '=', 'payments.consultation_id')
            ->where('consultations.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('payments.status', ['captured', 'partially_refunded', 'refunded', 'chargeback'])
            ->sum('payments.tax_minor');

        $refunded = (int) DB::table('refunds')
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->join('consultations', 'consultations.id', '=', 'payments.consultation_id')
            ->where('consultations.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('refunds.status', ['completed', 'processing'])
            ->sum('refunds.amount_minor');

        $serviceGross = (int) DB::table('payments')
            ->join('service_orders', 'service_orders.id', '=', 'payments.service_order_id')
            ->join('written_advice_orders', 'written_advice_orders.service_order_id', '=', 'service_orders.id')
            ->where('written_advice_orders.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('payments.status', ['captured', 'partially_refunded', 'refunded', 'chargeback'])
            ->sum('payments.total_minor');

        $serviceTax = (int) DB::table('payments')
            ->join('service_orders', 'service_orders.id', '=', 'payments.service_order_id')
            ->join('written_advice_orders', 'written_advice_orders.service_order_id', '=', 'service_orders.id')
            ->where('written_advice_orders.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('payments.status', ['captured', 'partially_refunded', 'refunded', 'chargeback'])
            ->sum('payments.tax_minor');

        $serviceRefunded = (int) DB::table('refunds')
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->join('service_orders', 'service_orders.id', '=', 'payments.service_order_id')
            ->join('written_advice_orders', 'written_advice_orders.service_order_id', '=', 'service_orders.id')
            ->where('written_advice_orders.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('refunds.status', ['completed', 'processing'])
            ->sum('refunds.amount_minor');

        $gross += $serviceGross;
        $tax += $serviceTax;
        $refunded += $serviceRefunded;

        $commission = $this->ledgerNetByCode($lawyerProfileId, 'platform_commission');
        $gatewayFee = $this->ledgerNetByCode($lawyerProfileId, 'gateway_fee');
        $pendingSettlement = (int) PendingEarning::query()
            ->where('lawyer_profile_id', $lawyerProfileId)
            ->where('status', 'pending')
            ->sum('net_minor');
        $disputedHeld = (int) PendingEarning::query()
            ->where('lawyer_profile_id', $lawyerProfileId)
            ->where('status', 'held')
            ->sum('net_minor');

        $disputedConsultations = (int) DB::table('consultations')
            ->join('disputes', 'disputes.consultation_id', '=', 'consultations.id')
            ->where('consultations.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('disputes.status', ['open', 'investigating'])
            ->sum('consultations.lawyer_payout_minor');
        $disputedHeld += $disputedConsultations;

        $disputedServiceOrders = (int) DB::table('service_orders')
            ->join('disputes', 'disputes.service_order_id', '=', 'service_orders.id')
            ->join('written_advice_orders', 'written_advice_orders.service_order_id', '=', 'service_orders.id')
            ->where('written_advice_orders.lawyer_profile_id', $lawyerProfileId)
            ->whereIn('disputes.status', ['open', 'investigating'])
            ->sum('service_orders.lawyer_payout_minor');
        $disputedHeld += $disputedServiceOrders;

        $deductions = $tax + $refunded + $commission + $gatewayFee;
        $wallet = LawyerWallet::query()->where('lawyer_profile_id', $lawyerProfileId)->first();
        $available = (int) ($wallet?->available_minor ?? 0);

        return [
            'gross_minor' => $gross,
            'platform_commission_minor' => $commission,
            'gateway_fee_minor' => $gatewayFee,
            'tax_minor' => $tax,
            'refunded_minor' => $refunded,
            'deductions_minor' => $deductions,
            'net_earnings_minor' => max(0, $gross - $deductions),
            'pending_settlement_minor' => $pendingSettlement,
            'disputed_held_minor' => $disputedHeld,
            'available_minor' => $available,
        ];
    }

    private function settleEarning(PendingEarning $earning): bool
    {
        $locked = PendingEarning::query()->whereKey($earning->id)->lockForUpdate()->first();

        if ($locked === null || $locked->status !== 'pending') {
            return false;
        }

        $transactionId = $this->transactionId('settlement:earning:'.$locked->id);

        if ($this->alreadyPosted($transactionId)) {
            $locked->update(['status' => 'settled']);

            return false;
        }

        $net = (int) $locked->net_minor;

        if ($net <= 0) {
            $locked->update(['status' => 'settled']);

            return true;
        }

        $wallet = $this->lockWallet($locked->lawyer_profile_id);
        $walletAccount = $this->lawyerWalletAccount($locked->lawyer_profile_id, $locked->currency);

        if (! $this->updateWallet($wallet, [
            'available_minor' => $wallet->available_minor + $net,
            'lifetime_earned_minor' => $wallet->lifetime_earned_minor + $net,
        ])) {
            return false;
        }

        $this->insertEntries($this->entries([
            [$walletAccount->id, 'credit', $net],
            ['platform_payable_lawyer', 'debit', $net],
        ], $transactionId, [
            'currency' => $locked->currency,
            'consultation_id' => $locked->consultation_id,
            'service_order_id' => $locked->service_order_id,
            'description' => 'Pending earnings settled',
            'metadata' => ['pending_earning_id' => $locked->id],
        ]));

        $locked->update(['status' => 'settled']);

        return true;
    }

    /**
     * @param  array<int, array{0: int|string, 1: string, 2: int}>  $definitions
     * @param  array<string, mixed>  $attributes
     * @return array<int, array<string, mixed>>
     */
    private function entries(array $definitions, string $transactionId, array $attributes): array
    {
        $entries = [];

        foreach ($definitions as [$account, $direction, $amount]) {
            if ($amount <= 0) {
                continue;
            }

            $entries[] = [
                'transaction_id' => $transactionId,
                'ledger_account_id' => is_int($account) ? $account : $this->accountId($account),
                'direction' => $direction,
                'amount_minor' => $amount,
                'currency' => $attributes['currency'] ?? 'INR',
                'consultation_id' => $attributes['consultation_id'] ?? null,
                'service_order_id' => $attributes['service_order_id'] ?? null,
                'payment_id' => $attributes['payment_id'] ?? null,
                'refund_id' => $attributes['refund_id'] ?? null,
                'withdrawal_id' => $attributes['withdrawal_id'] ?? null,
                'description' => $attributes['description'] ?? 'Ledger posting',
                'metadata' => $attributes['metadata'] ?? [],
                'created_at' => now(),
            ];
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertReversal(string $purpose, ?string $code, int $amount, Refund $refund, array $attributes): void
    {
        if ($code === null || $amount <= 0) {
            return;
        }

        $this->insertEntries($this->entries([
            [$code, 'debit', $amount],
            ['refund_expense', 'credit', $amount],
        ], $this->transactionId('refund:'.$refund->id.':'.$purpose), array_merge($attributes, [
            'description' => 'Refund '.str_replace('_', ' ', $purpose).' reversal',
        ])));
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function insertEntries(array $entries): void
    {
        foreach ($entries as $entry) {
            $entry['metadata'] = json_encode($entry['metadata'] ?? [], JSON_THROW_ON_ERROR);
            DB::table('ledger_entries')->insert($entry);
        }
    }

    private function alreadyPosted(string $transactionId): bool
    {
        return DB::table('ledger_entries')->where('transaction_id', $transactionId)->exists();
    }

    private function transactionId(string $scope): string
    {
        return substr(md5($scope), 0, 26);
    }

    private function accountId(string $code): int
    {
        return (int) LedgerAccount::query()->where('code', $code)->value('id');
    }

    private function lockWallet(int $lawyerProfileId): LawyerWallet
    {
        $this->ensureWallet($lawyerProfileId, 'INR');

        return LawyerWallet::query()->where('lawyer_profile_id', $lawyerProfileId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, int>  $values
     */
    private function updateWallet(LawyerWallet $wallet, array $values): bool
    {
        return LawyerWallet::query()
            ->where('lawyer_profile_id', $wallet->lawyer_profile_id)
            ->where('version', $wallet->version)
            ->update(array_merge($values, ['version' => $wallet->version + 1])) === 1;
    }

    private function lawyerWalletAccount(int $lawyerProfileId, string $currency): LedgerAccount
    {
        $code = 'lawyer_wallet:'.$lawyerProfileId;

        return LedgerAccount::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => 'Lawyer Wallet '.$lawyerProfileId,
                'type' => 'liability',
                'owner_type' => 'lawyer',
                'owner_id' => $lawyerProfileId,
                'currency' => $currency,
                'is_active' => true,
            ],
        );
    }

    private function gatewayFeeMinor(Payment $payment): int
    {
        $metadata = $payment->metadata ?? [];
        $fee = data_get($metadata, 'gateway_fee_minor', data_get($metadata, 'capture.gateway_fee_minor', 0));

        if (! is_numeric($fee) || (int) $fee <= 0) {
            $feeBps = $this->settingInt('payment.gateway_fee_bps', (int) config('payment.gateway_fee_bps', 0));
            $fee = (int) round((int) $payment->amount_minor * $feeBps / 10000);
        }

        return max(0, (int) $fee);
    }

    private function settlementDays(): int
    {
        return max(0, $this->settingInt('payout.earnings_settlement_days', (int) config('payment.earnings_settlement_days', 0)));
    }

    private function ledgerNetByCode(int $lawyerProfileId, string $code): int
    {
        $consultationNet = (int) DB::table('ledger_entries')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->join('consultations', 'consultations.id', '=', 'ledger_entries.consultation_id')
            ->where('consultations.lawyer_profile_id', $lawyerProfileId)
            ->where('ledger_accounts.code', $code)
            ->selectRaw("COALESCE(SUM(CASE WHEN ledger_entries.direction = 'credit' THEN ledger_entries.amount_minor ELSE -ledger_entries.amount_minor END), 0) AS total")
            ->value('total');

        $serviceOrderNet = (int) DB::table('ledger_entries')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->join('written_advice_orders', 'written_advice_orders.service_order_id', '=', 'ledger_entries.service_order_id')
            ->where('written_advice_orders.lawyer_profile_id', $lawyerProfileId)
            ->where('ledger_accounts.code', $code)
            ->selectRaw("COALESCE(SUM(CASE WHEN ledger_entries.direction = 'credit' THEN ledger_entries.amount_minor ELSE -ledger_entries.amount_minor END), 0) AS total")
            ->value('total');

        return $consultationNet + $serviceOrderNet;
    }
}
