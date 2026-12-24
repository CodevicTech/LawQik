<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\DocumentAnalysisOrder;
use App\Models\DraftingOrder;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\WrittenAdviceOrder;
use App\Services\AuditService;
use App\Services\ConsultationService;
use App\Services\DocumentAnalysisService;
use App\Services\DraftingService;
use App\Services\NotificationService;
use App\Services\ServiceOrderService;
use App\Services\WrittenAdviceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaidOrderController extends Controller
{
    private const PAID_STATUSES = ['captured', 'partially_refunded', 'refunded', 'chargeback'];

    private const RELATIONS = [
        'customer', 'consultation.consultationType', 'consultation.lawyerProfile',
        'serviceOrder.writtenAdviceOrder.lawyerProfile', 'serviceOrder.draftingOrder.lawyer',
        'serviceOrder.documentAnalysisOrder.lawyer', 'serviceOrder.documentAnalysisOrder.result',
    ];

    public function all(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d\\TH:i'],
            'to' => ['nullable', 'date_format:Y-m-d\\TH:i', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'service' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'in:newest,oldest,service'],
        ]);
        $consultations = DB::table('consultations as c')
            ->join('consultation_types as t', 't.id', '=', 'c.consultation_type_id')
            ->selectRaw("'consultation' as kind, c.id, c.public_id, c.customer_id, c.status, c.created_at,
                case when c.metadata->>'custom_service_id' is not null then 'custom_service'
                    when c.price_snapshot->'rules'->'document_review' is not null then 'document_review'
                    else t.code end as service,
                coalesce(c.price_snapshot->'rules'->'custom_service'->>'title',
                    c.price_snapshot->'rules'->'document_review'->>'type', t.name) as service_name");
        $services = DB::table('service_orders as s')
            ->selectRaw("'service' as kind, s.id, s.public_id, s.customer_id, s.status, s.created_at, s.service_type as service, null::text as service_name");
        $query = DB::query()->fromSub($consultations->unionAll($services), 'orders');
        $types = (clone $query)->distinct()->orderBy('service')->pluck('service');
        $rows = $query->leftJoin('users as customer', 'customer.id', '=', 'orders.customer_id')
            ->select('orders.*', 'customer.name as customer_name', 'customer.public_id as customer_key')
            ->when($request->boolean('unassigned'), fn ($q) => $q->where(fn ($cases)=>$cases->where('orders.kind','consultation')
                ->whereIn('orders.id',\App\Models\Consultation::manualOrders()->whereNull('lawyer_profile_id')
                    ->whereIn('status',['awaiting_assignment','offer_sent','waiting_customer_decision'])
                    ->whereHas('payments', fn ($p) => $p->whereIn('status',['captured','partially_refunded']))->select('id')))
                ->orWhere(fn ($other)=>$other->where('orders.kind','service')->whereIn('orders.id',ServiceOrder::needsLawyer()->select('id'))))
            ->when($request->boolean('attention'), fn ($query) => $query->whereIn('orders.status',
                ['paid','awaiting_assignment','offer_sent','waiting_customer_decision','disputed','assignment_failed']))
            ->when($filters['service'] ?? null, fn ($q, $type) => $q->where('orders.service', $type))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('orders.created_at', '>=', \Carbon\CarbonImmutable::parse($date, 'Asia/Kolkata')->toIso8601String()))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('orders.created_at', '<', \Carbon\CarbonImmutable::parse($date, 'Asia/Kolkata')->addMinute()->toIso8601String()))
            ->when(($filters['sort'] ?? null) === 'service', fn ($q) => $q->orderBy('orders.service')->orderBy('orders.service_name'))
            ->orderBy('orders.created_at', ($filters['sort'] ?? null) === 'oldest' ? 'asc' : 'desc')
            ->orderBy('orders.kind')->orderByDesc('orders.id')->paginate(25)->withQueryString();

        return view('admin.finance.all-orders', compact('rows', 'types', 'filters'));
    }

    public function service(ServiceOrder $serviceOrder): View|RedirectResponse
    {
        $payment = $serviceOrder->payments()->whereIn('status', self::PAID_STATUSES)->latest('id')->first();
        if ($payment) {
            return redirect()->route('admin.paid-orders.show', $payment);
        }

        return view('admin.finance.unpaid-order', ['order' => $serviceOrder->load('customer')]);
    }

    public function cancelService(Request $request, ServiceOrder $serviceOrder, WrittenAdviceService $advice, DraftingService $drafting, DocumentAnalysisService $analysis, AuditService $audit): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $actor = $request->user();
        try {
            if ($serviceOrder->isTerminal()) {
                throw ApiException::conflict('This order is already closed.');
            }
            match (true) {
                $serviceOrder->writtenAdviceOrder !== null => $advice->cancel($actor, $serviceOrder->writtenAdviceOrder, $reason),
                $serviceOrder->draftingOrder !== null => $drafting->cancel($actor, $serviceOrder->draftingOrder, $reason),
                $serviceOrder->documentAnalysisOrder !== null => $analysis->cancel($actor, $serviceOrder->documentAnalysisOrder, $reason),
                default => throw ApiException::conflict('This service does not support manual cancellation.'),
            };
        } catch (ApiException $exception) {
            return back()->withErrors(['reason' => $exception->getMessage()]);
        }
        $audit->record('service_order.admin_cancelled', ServiceOrder::class, $serviceOrder->id, null, ['reason' => $reason], $actor);

        return back()->with('success', 'Order cancelled.');
    }

    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $callbacks = $request->boolean('callbacks');
        $payments = $this->paidPayments()->with(self::RELATIONS)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('public_id', 'ilike', '%'.$search.'%')
                ->orWhereHas('customer', fn (Builder $query) => $query->where('name', 'ilike', '%'.$search.'%')->orWhere('email', 'ilike', '%'.$search.'%'))
                ->orWhereHas('consultation', fn (Builder $query) => $query->where('public_id', 'ilike', '%'.$search.'%'))
                ->orWhereHas('serviceOrder', fn (Builder $query) => $query->where('public_id', 'ilike', '%'.$search.'%'))))
            ->when(in_array($status, self::PAID_STATUSES, true), fn (Builder $query) => $query->where('status', $status))
            ->when($callbacks, fn (Builder $query) => $query->where('status', 'captured')->whereHas('consultation', fn (Builder $order) => $order
                ->where('status', 'awaiting_assignment')->whereJsonContains('metadata->business_callback_pending', true)))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.finance.paid-orders', [
            'payments' => $payments,
            'search' => $search,
            'status' => $status,
            'statuses' => self::PAID_STATUSES,
        ]);
    }

    public function completeCallback(Request $request, Payment $payment, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $payment, $audit): void {
            $order = $payment->consultation()->lockForUpdate()->firstOrFail();
            abort_unless($payment->fresh()->status === 'captured' && $order->status === 'awaiting_assignment', 409);
            if (! data_get($order->metadata, 'business_callback_pending')) {
                return;
            }
            $order->update([
                'expires_at' => null,
                'metadata' => [...$order->metadata, 'business_callback_pending' => false, 'business_callback_completed_at' => now()->toIso8601String()],
            ]);
            $audit->record('paid_order.business_callback_completed', $order::class, $order->id, null, [], $request->user());

        });

        return back()->with('success', 'Callback recorded. Select a lawyer to assign this order.');
    }

    public function show(Payment $payment): View
    {
        $this->assertPaid($payment);
        $payment->load(self::RELATIONS);
        $target = $this->assignmentTarget($payment->serviceOrder);
        $lawyers = $target === null ? collect() : $this->eligibleLawyers($target)->orderBy('display_name')->get();
        $order = $payment->serviceOrder;
        $consultation = $payment->consultation;
        $canClose = $consultation !== null
            ? ! in_array($consultation->status, ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'], true)
            : ($order !== null && in_array($order->status, [ServiceOrder::STATUS_PAID, ServiceOrder::STATUS_IN_PROGRESS, ServiceOrder::STATUS_DELIVERED], true)
                && ($order->writtenAdviceOrder !== null || $order->draftingOrder !== null || $order->documentAnalysisOrder !== null));

        return view('admin.finance.paid-order', [
            'payment' => $payment,
            'target' => $target,
            'lawyers' => $lawyers,
            'manualLawyers' => $consultation?->requiresAdminAssignment() ? LawyerProfile::with(['user','expertise.subcategory'])->orderBy('display_name')->get() : collect(),
            'canClose' => $canClose && in_array($payment->status, ['captured', 'partially_refunded'], true),
        ]);
    }

    public function assign(Request $request, Payment $payment, AuditService $audit, NotificationService $notifications): RedirectResponse
    {
        $this->assertPaid($payment);
        $data = $request->validate(['lawyer_profile_id' => ['required', 'integer']]);

        DB::transaction(function () use ($payment, $data, $request, $audit, $notifications): void {
            $order = ServiceOrder::query()->findOrFail($payment->service_order_id);
            $target = $this->assignmentTarget($order, lock: true);
            if ($target === null) {
                throw ValidationException::withMessages(['lawyer_profile_id' => 'This order cannot be assigned in its current state.']);
            }
            $order = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);
            $paid = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($paid->status, ['captured', 'partially_refunded'], true) || $order->isTerminal()) {
                throw ValidationException::withMessages(['lawyer_profile_id' => 'This order is no longer open for assignment.']);
            }
            $lawyer = $this->eligibleLawyers($target)->find($data['lawyer_profile_id']);
            if ($lawyer === null) {
                throw ValidationException::withMessages(['lawyer_profile_id' => 'Choose an active, verified lawyer eligible for this order.']);
            }

            $assignment = $target instanceof WrittenAdviceOrder
                ? ['lawyer_profile_id' => $lawyer->id]
                : ['assigned_lawyer_id' => $lawyer->user_id];
            $before = $target->only(array_keys($assignment));
            if ($before == $assignment) {
                return;
            }

            if ($target instanceof WrittenAdviceOrder && $target->status === WrittenAdviceOrder::STATUS_AWAITING_LAWYER) {
                $assignment += [
                    'status' => WrittenAdviceOrder::STATUS_ASSIGNED,
                    'assigned_at' => now(),
                    'delivery_deadline_at' => now()->addHours((int) data_get($target->price_snapshot, 'delivery_deadline_hours', 72)),
                ];
            }
            $target->update($assignment);
            $audit->record('paid_order.lawyer_assigned', $target::class, $target->id, $before, $assignment, $request->user());

            $metadata = match (true) {
                $target instanceof WrittenAdviceOrder => ['written_advice_order_public_id' => $target->public_id],
                $target instanceof DraftingOrder => ['drafting_order_public_id' => $target->public_id],
                default => ['document_analysis_order_public_id' => $target->public_id],
            };
            $notifications->notify($order->customer, 'paid_order.assigned', 'Lawyer assigned', 'A lawyer has been assigned to your order.', $metadata);
            $notifications->notify($lawyer->user, 'paid_order.assigned', 'Order assigned', 'An administrator assigned an order to you.', $metadata);
        });

        return back()->with('success', 'Lawyer assignment saved.');
    }

    public function close(
        Request $request,
        Payment $payment,
        ConsultationService $consultations,
        WrittenAdviceService $writtenAdvice,
        DraftingService $drafting,
        DocumentAnalysisService $analysis,
        ServiceOrderService $serviceOrders,
        AuditService $audit,
    ): RedirectResponse {
        $this->assertPaid($payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $actor = $request->user();
        $consultation = $payment->consultation;
        $order = $payment->serviceOrder;
        $before = ['status' => $consultation?->status ?? $order?->status];

        try {
            if (! in_array($payment->status, ['captured', 'partially_refunded'], true)) {
                throw ApiException::conflict('This payment has already been closed.');
            }
            if ($order !== null && $order->isTerminal()) {
                throw ApiException::conflict('This order has already been closed.');
            }
            if ($consultation !== null) {
                if ($consultation->status === 'active') {
                    $consultations->end($consultation, $actor, adminClose: true);
                } else {
                    $consultations->cancel($actor, $consultation, ['reason_code' => 'admin_closed', 'reason_text' => $data['reason']]);
                }
            } elseif ($order?->writtenAdviceOrder !== null) {
                $advice = $order->writtenAdviceOrder;
                if ($advice->deliverable_attachment_id !== null) {
                    $writtenAdvice->complete($actor, $advice);
                } else {
                    $writtenAdvice->cancel($actor, $advice, $data['reason']);
                }
            } elseif ($order?->draftingOrder !== null) {
                $draft = $order->draftingOrder;
                if (in_array($draft->status, [DraftingOrder::STATUS_APPROVED, DraftingOrder::STATUS_DELIVERED], true)) {
                    DB::transaction(function () use ($draft, $drafting, $actor, $serviceOrders, $order): void {
                        $draft = DraftingOrder::query()->lockForUpdate()->findOrFail($draft->id);
                        if (! in_array($draft->status, [DraftingOrder::STATUS_APPROVED, DraftingOrder::STATUS_DELIVERED], true)) {
                            throw ApiException::conflict('This draft is no longer ready to close.');
                        }
                        if ($draft->status === DraftingOrder::STATUS_APPROVED) {
                            $drafting->deliver($draft, $actor);
                        }
                        $draft->update(['status' => DraftingOrder::STATUS_COMPLETED]);
                        $serviceOrders->markCompleted($order);
                    });
                } else {
                    $drafting->cancel($actor, $draft, $data['reason']);
                }
            } elseif ($order?->documentAnalysisOrder !== null) {
                $document = $order->documentAnalysisOrder;
                if ($document->status === DocumentAnalysisOrder::STATUS_COMPLETED) {
                    if ($document->lawyer_review_requested && ! $document->result?->advocate_reviewed) {
                        throw ApiException::conflict('The requested lawyer review must be completed before closing this order.');
                    }
                    $serviceOrders->markCompleted($order);
                } else {
                    $analysis->cancel($actor, $document, $data['reason']);
                }
            } else {
                throw ApiException::conflict('This order has no manual fulfillment to close.');
            }
        } catch (ApiException $exception) {
            return back()->withErrors(['reason' => $exception->getMessage()]);
        }

        $audit->record('paid_order.closed', Payment::class, $payment->id, $before, [
            'status' => $consultation?->fresh()->status ?? $order?->fresh()->status,
            'reason' => $data['reason'],
        ], $actor);

        return back()->with('success', 'Order closed.');
    }

    private function paidPayments(): Builder
    {
        return Payment::query()->whereIn('status', self::PAID_STATUSES)
            ->where(fn (Builder $query) => $query->whereNotNull('consultation_id')->orWhereNotNull('service_order_id'));
    }

    private function assertPaid(Payment $payment): void
    {
        abort_unless(in_array($payment->status, self::PAID_STATUSES, true)
            && ($payment->consultation_id !== null || $payment->service_order_id !== null), 404);
    }

    private function assignmentTarget(?ServiceOrder $order, bool $lock = false): WrittenAdviceOrder|DraftingOrder|DocumentAnalysisOrder|null
    {
        if ($order === null || ! in_array($order->status, [ServiceOrder::STATUS_PAID, ServiceOrder::STATUS_IN_PROGRESS], true)) {
            return null;
        }

        return $order->writtenAdviceOrder()->whereIn('status', [
            WrittenAdviceOrder::STATUS_AWAITING_LAWYER, WrittenAdviceOrder::STATUS_ASSIGNED, WrittenAdviceOrder::STATUS_IN_PROGRESS,
        ])->whereNull('deliverable_attachment_id')->when($lock, fn ($query) => $query->lockForUpdate())->first()
            ?? $order->draftingOrder()->whereIn('status', [
                DraftingOrder::STATUS_AWAITING_REVIEW, DraftingOrder::STATUS_LAWYER_REVIEW,
            ])->when($lock, fn ($query) => $query->lockForUpdate())->first()
            ?? $order->documentAnalysisOrder()->where('lawyer_review_requested', true)
                ->whereIn('status', [DocumentAnalysisOrder::STATUS_PROCESSING, DocumentAnalysisOrder::STATUS_COMPLETED])
                ->whereDoesntHave('result', fn (Builder $query) => $query->where('advocate_reviewed', true))
                ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    private function eligibleLawyers(WrittenAdviceOrder|DraftingOrder|DocumentAnalysisOrder $order): Builder
    {
        return LawyerProfile::query()->where('is_active', true)->where('verification_status', 'approved')
            ->whereHas('user', fn (Builder $query) => $query->where('status', 'active')->whereHas('roles', fn (Builder $query) => $query->where('name', 'lawyer')))
            ->when($order instanceof WrittenAdviceOrder, fn (Builder $query) => $query->whereHas('expertise',
                fn (Builder $expertise) => $expertise->where('subcategory_id', $order->subcategory_id)->where('is_active', true)));
    }
}
