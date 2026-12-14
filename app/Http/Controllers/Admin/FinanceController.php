<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\LawyerWallet;
use App\Models\Payment;
use App\Models\ReconciliationRecord;
use App\Models\Refund;
use App\Models\WithdrawalRequest;
use App\Services\AuditService;
use App\Services\PaymentService;
use App\Services\PayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly PayoutService $payoutService,
        private readonly AuditService $auditService,
    ) {}

    public function payments(Request $request): View
    {
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $payments = Payment::query()
            ->with(['customer', 'consultation'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('public_id', 'ilike', '%'.$search.'%')
                    ->orWhere('provider_payment_id', 'ilike', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('email', 'ilike', '%'.$search.'%'));
            }))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.finance.payments', [
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function payment(Payment $payment): View
    {
        $payment->load(['customer', 'consultation', 'transactions', 'refunds', 'ledgerEntries.account']);

        $refundRemaining = max(0, $payment->total_minor - $payment->refunds
            ->whereIn('status', ['requested', 'approved', 'processing', 'completed'])->sum('amount_minor'));

        return view('admin.finance.payment', compact('payment', 'refundRemaining'));
    }

    public function capture(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'provider_payment_id' => ['sometimes', 'nullable', 'string', 'max:150'],
        ]);

        $this->paymentService->capture($payment, [], $data['provider_payment_id'] ?? null);

        $this->auditService->record('payment.captured_by_admin', Payment::class, $payment->id,
            ['status' => 'pending'], ['status' => 'captured'], auth()->user());

        return back()->with('success', 'Payment captured successfully.');
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $refund = $this->paymentService->refund($payment, (int) $data['amount_minor'], $data['reason'], $request->user());
        } catch (ApiException $exception) {
            return back()->withErrors(['refund' => $exception->getMessage()]);
        }

        return back()->with('success', 'Refund status: '.str_replace('_', ' ', $refund->status).'.');
    }

    public function refunds(Request $request): View
    {
        $status = $request->string('status')->toString();

        $refunds = Refund::query()
            ->with(['payment', 'consultation', 'requester'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.finance.refunds', ['refunds' => $refunds, 'status' => $status]);
    }

    public function earnings(Request $request): View
    {
        $search = $request->string('q')->toString();

        $wallets = LawyerWallet::query()
            ->with('lawyerProfile')
            ->when($search !== '', fn ($query) => $query->whereHas('lawyerProfile', fn ($lawyerQuery) => $lawyerQuery
                ->where('display_name', 'ilike', '%'.$search.'%')))
            ->orderByDesc('lifetime_earned_minor')
            ->paginate(25)
            ->withQueryString();

        $breakdowns = $wallets->getCollection()->mapWithKeys(fn (LawyerWallet $wallet): array => [
            $wallet->lawyer_profile_id => $this->payoutService->earningsBreakdownForProfile($wallet->lawyer_profile_id),
        ]);

        return view('admin.finance.earnings', [
            'wallets' => $wallets,
            'search' => $search,
            'breakdowns' => $breakdowns,
        ]);
    }

    public function reconciliations(): View
    {
        $records = ReconciliationRecord::query()
            ->latest('period')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.finance.reconciliations', ['records' => $records]);
    }

    public function withdrawals(Request $request): View
    {
        $status = $request->string('status')->toString();

        $withdrawals = WithdrawalRequest::query()
            ->with(['lawyerProfile', 'payoutAccount', 'reviewer'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.finance.withdrawals', ['withdrawals' => $withdrawals, 'status' => $status]);
    }

    public function withdrawal(WithdrawalRequest $withdrawal): View
    {
        $withdrawal->load(['lawyerProfile', 'payoutAccount', 'reviewer']);

        return view('admin.finance.withdrawal', ['withdrawal' => $withdrawal]);
    }

    public function reviewWithdrawal(Request $request, WithdrawalRequest $withdrawal): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $this->payoutService->reviewWithdrawal(auth()->user(), $withdrawal, $data['decision'], $data['notes'] ?? null);

        return back()->with('success', 'Withdrawal '.($data['decision'] === 'approve' ? 'approved' : 'rejected').'.');
    }

    public function markWithdrawalPaid(Request $request, WithdrawalRequest $withdrawal): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:150'],
        ]);

        $this->payoutService->markPaid(auth()->user(), $withdrawal, $data['reference']);

        return back()->with('success', 'Withdrawal marked as paid.');
    }

    public function failWithdrawal(Request $request, WithdrawalRequest $withdrawal): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->payoutService->failWithdrawal(auth()->user(), $withdrawal, $data['reason']);

        return back()->with('success', 'Withdrawal marked as failed.');
    }
}
