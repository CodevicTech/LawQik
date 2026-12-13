<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\ReconciliationRecord;
use App\Models\WithdrawalRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--period= : Period in YYYY-MM-DD format; defaults to today}';

    protected $description = 'Reconcile captured payments, ledger entries, invoices and withdrawals for a period';

    public function handle(): int
    {
        $periodOption = $this->option('period');
        $period = is_string($periodOption) && $periodOption !== ''
            ? Carbon::parse($periodOption)->toDateString()
            : Carbon::today()->toDateString();

        $providers = Payment::query()
            ->whereDate('captured_at', $period)
            ->distinct()
            ->pluck('provider')
            ->all();

        foreach ($providers as $provider) {
            $this->reconcileProvider($period, (string) $provider);
        }

        $this->reconcileWithdrawals($period);

        $this->info(sprintf('Reconciled %d provider(s) for %s.', count($providers), $period));

        return self::SUCCESS;
    }

    private function reconcileProvider(string $period, string $provider): void
    {
        $payments = Payment::query()
            ->where('provider', $provider)
            ->whereDate('captured_at', $period)
            ->whereIn('status', ['captured', 'partially_refunded', 'refunded', 'chargeback'])
            ->get(['id', 'total_minor']);

        $expectedCount = $payments->count();
        $expectedAmount = (int) $payments->sum('total_minor');

        $ledger = DB::table('ledger_entries')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->join('payments', 'payments.id', '=', 'ledger_entries.payment_id')
            ->where('payments.provider', $provider)
            ->where('ledger_accounts.code', 'customer_receivable')
            ->where('ledger_entries.direction', 'debit')
            ->whereDate('ledger_entries.created_at', $period)
            ->selectRaw('COUNT(*) AS entry_count, COALESCE(SUM(ledger_entries.amount_minor), 0) AS total_minor')
            ->first();

        $invoices = DB::table('invoices')
            ->join('consultations', 'consultations.id', '=', 'invoices.consultation_id')
            ->join('payments', 'payments.consultation_id', '=', 'consultations.id')
            ->where('payments.provider', $provider)
            ->whereDate('payments.captured_at', $period)
            ->whereDate('invoices.issued_at', $period)
            ->selectRaw('COUNT(DISTINCT invoices.id) AS invoice_count, COALESCE(SUM(invoices.amount_minor + invoices.tax_minor), 0) AS total_minor')
            ->first();

        $discrepancies = [];
        $ledgerCount = (int) ($ledger->entry_count ?? 0);
        $ledgerAmount = (int) ($ledger->total_minor ?? 0);
        $invoiceCount = (int) ($invoices->invoice_count ?? 0);
        $invoiceAmount = (int) ($invoices->total_minor ?? 0);

        if ($ledgerCount !== $expectedCount) {
            $discrepancies[] = 'ledger_count_mismatch';
        }

        if ($ledgerAmount !== $expectedAmount) {
            $discrepancies[] = 'ledger_amount_mismatch';
        }

        if ($invoiceCount !== $expectedCount) {
            $discrepancies[] = 'invoice_count_mismatch';
        }

        if ($invoiceAmount !== $expectedAmount) {
            $discrepancies[] = 'invoice_amount_mismatch';
        }

        ReconciliationRecord::query()->updateOrCreate(
            ['period' => $period, 'provider' => $provider],
            [
                'expected_count' => $expectedCount,
                'actual_count' => $ledgerCount,
                'expected_amount_minor' => $expectedAmount,
                'actual_amount_minor' => $ledgerAmount,
                'discrepancies' => $discrepancies,
                'has_discrepancy' => $discrepancies !== [],
                'checked_at' => now(),
            ],
        );
    }

    private function reconcileWithdrawals(string $period): void
    {
        $withdrawals = WithdrawalRequest::query()
            ->where('status', 'paid')
            ->whereDate('paid_at', $period)
            ->get(['id', 'amount_minor']);

        $expectedCount = $withdrawals->count();
        $expectedAmount = (int) $withdrawals->sum('amount_minor');

        $ledger = DB::table('ledger_entries')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->where('ledger_entries.description', 'Withdrawal debit')
            ->where('ledger_entries.direction', 'debit')
            ->whereDate('ledger_entries.created_at', $period)
            ->selectRaw('COUNT(*) AS entry_count, COALESCE(SUM(ledger_entries.amount_minor), 0) AS total_minor')
            ->first();

        $actualCount = (int) ($ledger->entry_count ?? 0);
        $actualAmount = (int) ($ledger->total_minor ?? 0);
        $discrepancies = [];

        if ($actualCount !== $expectedCount) {
            $discrepancies[] = 'withdrawal_count_mismatch';
        }

        if ($actualAmount !== $expectedAmount) {
            $discrepancies[] = 'withdrawal_amount_mismatch';
        }

        ReconciliationRecord::query()->updateOrCreate(
            ['period' => $period, 'provider' => 'payout'],
            [
                'expected_count' => $expectedCount,
                'actual_count' => $actualCount,
                'expected_amount_minor' => $expectedAmount,
                'actual_amount_minor' => $actualAmount,
                'discrepancies' => $discrepancies,
                'has_discrepancy' => $discrepancies !== [],
                'checked_at' => now(),
            ],
        );
    }
}
