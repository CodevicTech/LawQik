<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\ConsultationReview;
use App\Models\CouponRedemption;
use App\Models\CreditTransaction;
use App\Models\DocumentAnalysisOrder;
use App\Models\DraftingOrder;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Models\WrittenAdviceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);

        $payments = Payment::query()->whereBetween('created_at', [$from, $to]);
        $consultations = Consultation::query()->whereBetween('created_at', [$from, $to]);
        $refunds = Refund::query()->whereBetween('created_at', [$from, $to]);
        $withdrawals = WithdrawalRequest::query()->whereBetween('created_at', [$from, $to]);
        $serviceOrders = ServiceOrder::query()->whereBetween('created_at', [$from, $to]);
        $aiUsage = AiUsageLog::query()->whereBetween('created_at', [$from, $to]);
        $creditTransactions = CreditTransaction::query()->whereBetween('created_at', [$from, $to]);

        return view('admin.reports.index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => [
                'consultations' => (clone $consultations)->count(),
                'completed' => (clone $consultations)->where('status', 'completed')->count(),
                'cancelled' => (clone $consultations)->where('status', 'cancelled')->count(),
                'revenue_minor' => (int) (clone $payments)->where('status', 'captured')->sum('total_minor'),
                'refunded_minor' => (int) (clone $refunds)->sum('amount_minor'),
                'commission_minor' => (int) (clone $consultations)->sum('platform_commission_minor'),
                'withdrawn_minor' => (int) (clone $withdrawals)->where('status', 'paid')->sum('net_minor'),
                'new_users' => User::query()->whereBetween('created_at', [$from, $to])->count(),
                'service_orders' => (clone $serviceOrders)->count(),
                'written_advice' => WrittenAdviceOrder::query()->whereBetween('created_at', [$from, $to])->count(),
                'document_analysis' => DocumentAnalysisOrder::query()->whereBetween('created_at', [$from, $to])->count(),
                'drafting' => DraftingOrder::query()->whereBetween('created_at', [$from, $to])->count(),
                'ai_questions' => (clone $aiUsage)->where('status', AiUsageLog::STATUS_SUCCESS)->count(),
                'credits_purchased' => (clone $creditTransactions)
                    ->where('type', CreditTransaction::TYPE_PURCHASE)
                    ->sum('credits'),
                'coupon_discount_minor' => (int) CouponRedemption::query()
                    ->whereBetween('created_at', [$from, $to])
                    ->where('status', CouponRedemption::STATUS_APPLIED)
                    ->sum('discount_minor'),
            ],
        ]);
    }

    public function export(Request $request, string $dataset): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        $query = match ($dataset) {
            'consultations' => Consultation::query()
                ->with(['customer', 'lawyerProfile'])
                ->whereBetween('created_at', [$from, $to]),
            'payments' => Payment::query()
                ->with('customer')
                ->whereBetween('created_at', [$from, $to]),
            'refunds' => Refund::query()
                ->with('payment')
                ->whereBetween('created_at', [$from, $to]),
            'withdrawals' => WithdrawalRequest::query()
                ->with('lawyerProfile')
                ->whereBetween('created_at', [$from, $to]),
            'users' => User::query()->whereBetween('created_at', [$from, $to]),
            'reviews' => ConsultationReview::query()
                ->with(['customer', 'lawyerProfile'])
                ->whereBetween('created_at', [$from, $to]),
            'audit' => AuditLog::query()->whereBetween('created_at', [$from, $to]),
            'service_orders' => ServiceOrder::query()
                ->with('customer')
                ->whereBetween('created_at', [$from, $to]),
            'written_advice' => WrittenAdviceOrder::query()
                ->with(['customer', 'lawyerProfile'])
                ->whereBetween('created_at', [$from, $to]),
            'document_analysis' => DocumentAnalysisOrder::query()
                ->with(['user', 'result'])
                ->whereBetween('created_at', [$from, $to]),
            'drafting' => DraftingOrder::query()
                ->with(['user', 'lawyer'])
                ->whereBetween('created_at', [$from, $to]),
            'ai_usage' => AiUsageLog::query()
                ->with('user')
                ->whereBetween('created_at', [$from, $to]),
            'credit_transactions' => CreditTransaction::query()
                ->with('user')
                ->whereBetween('created_at', [$from, $to]),
            'coupon_redemptions' => CouponRedemption::query()
                ->with(['user', 'coupon'])
                ->whereBetween('created_at', [$from, $to]),
            default => abort(404),
        };

        $rows = $this->rowsFor($dataset, $query);
        $filename = $dataset.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $rows['headers']);

            foreach ($rows['records'] as $record) {
                fputcsv($handle, $record);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $from = $request->filled('from')
            ? Carbon::parse($request->string('from')->toString())->startOfDay()
            : now()->subDays(29)->startOfDay();

        $to = $request->filled('to')
            ? Carbon::parse($request->string('to')->toString())->endOfDay()
            : now()->endOfDay();

        return [$from, $to];
    }

    /**
     * @param  Builder<*>  $query
     * @return array{headers: array<int, string>, records: iterable<int, array<int, mixed>>}
     */
    private function rowsFor(string $dataset, Builder $query): array
    {
        $records = $query->latest('created_at')->cursor();

        return match ($dataset) {
            'consultations' => [
                'headers' => ['Reference', 'Customer', 'Lawyer', 'Mode', 'Status', 'Total', 'Commission', 'Payout', 'Created'],
                'records' => $records->map(fn (Consultation $consultation): array => [
                    $consultation->public_id,
                    $consultation->customer?->name,
                    $consultation->lawyerProfile?->display_name,
                    $consultation->mode,
                    $consultation->status,
                    $consultation->total_minor,
                    $consultation->platform_commission_minor,
                    $consultation->lawyer_payout_minor,
                    $consultation->created_at?->toDateTimeString(),
                ]),
            ],
            'payments' => [
                'headers' => ['Reference', 'Customer', 'Status', 'Method', 'Total', 'Tax', 'Captured', 'Created'],
                'records' => $records->map(fn (Payment $payment): array => [
                    $payment->public_id,
                    $payment->customer?->name,
                    $payment->status,
                    $payment->method,
                    $payment->total_minor,
                    $payment->tax_minor,
                    $payment->captured_at?->toDateTimeString(),
                    $payment->created_at?->toDateTimeString(),
                ]),
            ],
            'refunds' => [
                'headers' => ['Reference', 'Payment', 'Amount', 'Status', 'Reason', 'Created'],
                'records' => $records->map(fn (Refund $refund): array => [
                    $refund->public_id,
                    $refund->payment?->public_id,
                    $refund->amount_minor,
                    $refund->status,
                    $refund->reason,
                    $refund->created_at?->toDateTimeString(),
                ]),
            ],
            'withdrawals' => [
                'headers' => ['Reference', 'Lawyer', 'Amount', 'Fee', 'Net', 'Status', 'Requested'],
                'records' => $records->map(fn (WithdrawalRequest $withdrawal): array => [
                    $withdrawal->public_id,
                    $withdrawal->lawyerProfile?->display_name,
                    $withdrawal->amount_minor,
                    $withdrawal->fee_minor,
                    $withdrawal->net_minor,
                    $withdrawal->status,
                    $withdrawal->created_at?->toDateTimeString(),
                ]),
            ],
            'users' => [
                'headers' => ['Name', 'Email', 'Account type', 'Status', 'Created'],
                'records' => $records->map(fn (User $user): array => [
                    $user->name,
                    $user->email,
                    $user->account_type,
                    $user->status,
                    $user->created_at?->toDateTimeString(),
                ]),
            ],
            'reviews' => [
                'headers' => ['Consultation', 'Customer', 'Lawyer', 'Rating', 'Status', 'Comment', 'Created'],
                'records' => $records->map(fn (ConsultationReview $review): array => [
                    $review->consultation_id,
                    $review->customer?->name,
                    $review->lawyerProfile?->display_name,
                    $review->rating,
                    $review->status,
                    $review->comment,
                    $review->created_at?->toDateTimeString(),
                ]),
            ],
            'audit' => [
                'headers' => ['Created', 'Action', 'Actor type', 'Actor id', 'Subject type', 'Subject id'],
                'records' => $records->map(fn (AuditLog $log): array => [
                    $log->created_at?->toDateTimeString(),
                    $log->action,
                    $log->actor_type,
                    $log->actor_id,
                    $log->subject_type,
                    $log->subject_id,
                ]),
            ],
            'service_orders' => [
                'headers' => ['Reference', 'Customer', 'Service', 'Status', 'Amount', 'Tax', 'Discount', 'Total', 'Created'],
                'records' => $records->map(fn (ServiceOrder $order): array => [
                    $order->public_id,
                    $order->customer?->name,
                    $order->service_type,
                    $order->status,
                    $order->amount_minor,
                    $order->tax_minor,
                    $order->discount_minor,
                    $order->total_minor,
                    $order->created_at?->toDateTimeString(),
                ]),
            ],
            'written_advice' => [
                'headers' => ['Reference', 'Customer', 'Subject', 'Status', 'Follow-ups', 'Created'],
                'records' => $records->map(fn (WrittenAdviceOrder $order): array => [
                    $order->public_id,
                    $order->customer?->name,
                    $order->subject,
                    $order->status,
                    $order->followups_used.'/'.$order->followup_limit,
                    $order->created_at?->toDateTimeString(),
                ]),
            ],
            'document_analysis' => [
                'headers' => ['Reference', 'Customer', 'Classification', 'Advocate review', 'Status', 'Created'],
                'records' => $records->map(fn (DocumentAnalysisOrder $order): array => [
                    $order->public_id,
                    $order->user?->name,
                    $order->result?->classification,
                    $order->lawyer_review_requested ? 'Requested' : 'No',
                    $order->status,
                    $order->created_at?->toDateTimeString(),
                ]),
            ],
            'drafting' => [
                'headers' => ['Reference', 'Customer', 'Draft type', 'Advocate', 'Status', 'Approved', 'Created'],
                'records' => $records->map(fn (DraftingOrder $order): array => [
                    $order->public_id,
                    $order->user?->name,
                    $order->draft_type,
                    $order->lawyer?->name,
                    $order->status,
                    $order->approved_at?->toDateTimeString(),
                    $order->created_at?->toDateTimeString(),
                ]),
            ],
            'ai_usage' => [
                'headers' => ['Reference', 'User', 'Provider', 'Model', 'Status', 'Prompt tokens', 'Completion tokens', 'Cost', 'Created'],
                'records' => $records->map(fn (AiUsageLog $log): array => [
                    $log->public_id,
                    $log->user?->name,
                    $log->provider,
                    $log->model,
                    $log->status,
                    $log->prompt_tokens,
                    $log->completion_tokens,
                    $log->cost_minor,
                    $log->created_at?->toDateTimeString(),
                ]),
            ],
            'credit_transactions' => [
                'headers' => ['Reference', 'User', 'Type', 'Credits', 'Balance after', 'Reason', 'Created'],
                'records' => $records->map(fn (CreditTransaction $transaction): array => [
                    $transaction->public_id,
                    $transaction->user?->name,
                    $transaction->type,
                    $transaction->credits,
                    $transaction->balance_after,
                    $transaction->reason,
                    $transaction->created_at?->toDateTimeString(),
                ]),
            ],
            'coupon_redemptions' => [
                'headers' => ['Reference', 'Coupon', 'Customer', 'Service', 'Original', 'Discount', 'Final', 'Status', 'Created'],
                'records' => $records->map(fn (CouponRedemption $redemption): array => [
                    $redemption->public_id,
                    $redemption->coupon?->code,
                    $redemption->user?->name,
                    $redemption->service_type,
                    $redemption->original_amount_minor,
                    $redemption->discount_minor,
                    $redemption->final_amount_minor,
                    $redemption->status,
                    $redemption->created_at?->toDateTimeString(),
                ]),
            ],
        };
    }
}
