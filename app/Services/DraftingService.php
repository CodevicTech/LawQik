<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\GenerateDraft;
use App\Models\AiUsageLog;
use App\Models\DraftingOrder;
use App\Models\DraftingVersion;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class DraftingService
{
    public const DRAFT_TYPES = [
        'rental_agreement',
        'employment_agreement',
        'service_agreement',
        'legal_notice',
        'affidavit',
        'power_of_attorney',
        'will',
        'petition',
    ];

    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly PaymentService $paymentService,
        private readonly ServiceFeeService $serviceFeeService,
        private readonly AiProvider $provider,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @param  array<string, mixed>  $inputs
     * @return array{order: DraftingOrder, payment: Payment, checkout: array<string, mixed>}
     */
    public function createOrder(
        User $customer,
        string $draftType,
        string $language,
        array $inputs,
        ?string $couponCode = null,
    ): array {
        if (! in_array($draftType, self::DRAFT_TYPES, true)) {
            throw ApiException::validation('Unsupported draft type.', ['draft_type' => ['Choose a supported draft type.']]);
        }

        $quote = $this->serviceFeeService->quote('drafting');

        $serviceOrder = $this->checkoutService->createServiceOrder($customer, 'drafting', [
            'amount_minor' => $quote['base_minor'],
            'tax_minor' => $quote['tax_minor'],
            'total_minor' => $quote['total_minor'],
            'currency' => $quote['currency'],
            'platform_commission_minor' => $quote['platform_commission_minor'],
            'lawyer_payout_minor' => $quote['lawyer_payout_minor'],
            'price_snapshot' => $quote['price_snapshot'],
        ], [
            'draft_type' => $draftType,
            'language' => $language,
        ]);

        $order = DraftingOrder::query()->create([
            'user_id' => $customer->id,
            'service_order_id' => $serviceOrder->id,
            'draft_type' => $draftType,
            'language' => $language === 'hi' ? 'hi' : 'en',
            'inputs' => $inputs,
            'status' => DraftingOrder::STATUS_PENDING_PAYMENT,
        ]);

        $paymentResult = $this->paymentService->createOrderForServiceOrder($customer, $serviceOrder, null, $couponCode);

        return [
            'order' => $order->fresh(),
            'payment' => $paymentResult['payment'],
            'checkout' => $paymentResult['checkout'],
        ];
    }

    public function activate(DraftingOrder $order): DraftingOrder
    {
        if ($order->status !== DraftingOrder::STATUS_PENDING_PAYMENT) {
            return $order;
        }

        $order->update(['status' => DraftingOrder::STATUS_AI_DRAFTING]);
        $this->notifyCustomer(
            $order,
            'drafting.started',
            'Draft preparation started',
            'We are preparing your draft. It will remain preliminary until an advocate approves it.',
        );
        GenerateDraft::dispatch($order->id);

        return $order->fresh();
    }

    public function generateDraft(DraftingOrder $order): DraftingOrder
    {
        if ($order->status !== DraftingOrder::STATUS_AI_DRAFTING) {
            return $order;
        }

        $startedAt = microtime(true);

        try {
            $generated = $this->provider->answer(
                $this->systemPrompt((string) $order->language),
                $this->buildPrompt($order),
                (string) $order->language,
            );
        } catch (ApiException $exception) {
            $order->update([
                'status' => DraftingOrder::STATUS_FAILED,
                'failure_reason' => $exception->getMessage(),
            ]);
            $this->logUsage($order, AiUsageLog::STATUS_FAILED, [], 0, 0, $startedAt, $exception->getMessage());
            $this->notifyCustomer(
                $order,
                'drafting.failed',
                'Draft could not be prepared',
                'The drafting service could not prepare your draft. Please try again.',
            );

            return $order->fresh();
        }

        $content = trim($generated['text']);

        if ($content === '') {
            $order->update([
                'status' => DraftingOrder::STATUS_FAILED,
                'failure_reason' => 'The drafting service returned an empty draft.',
            ]);
            $this->logUsage($order, AiUsageLog::STATUS_FAILED, [], 0, 0, $startedAt, 'Empty draft.');
            $this->notifyCustomer(
                $order,
                'drafting.failed',
                'Draft could not be prepared',
                'The drafting service returned an empty draft. Please try again.',
            );

            return $order->fresh();
        }

        $path = sprintf('users/%d/drafts/%s/ai-v1.txt', $order->user_id, $order->public_id);
        Storage::disk((string) config('document.disk', 'private'))->put($path, $content, 'private');

        DB::transaction(function () use ($order, $path, $generated): void {
            DraftingVersion::query()->create([
                'order_id' => $order->id,
                'version_number' => 1,
                'author_role' => DraftingVersion::AUTHOR_AI,
                'content_path' => $path,
                'is_approved' => false,
                'metadata' => [
                    'ai_generated' => true,
                    'advocate_approved' => false,
                    'prompt_tokens' => (int) $generated['prompt_tokens'],
                    'completion_tokens' => (int) $generated['completion_tokens'],
                    'cost_minor' => (int) $generated['cost_minor'],
                ],
            ]);

            $order->update(['status' => DraftingOrder::STATUS_AWAITING_REVIEW]);
        });

        $this->logUsage(
            $order,
            AiUsageLog::STATUS_SUCCESS,
            $generated,
            (int) $generated['prompt_tokens'],
            (int) $generated['completion_tokens'],
            $startedAt,
        );

        $this->notifyCustomer(
            $order,
            'drafting.awaiting_review',
            'Draft ready for advocate review',
            'Your AI draft is ready. It is not advocate-approved yet; an advocate must review it before delivery.',
        );

        return $order->fresh();
    }

    public function listForUser(User $customer): LengthAwarePaginator
    {
        return DraftingOrder::query()
            ->where('user_id', $customer->id)
            ->with('versions')
            ->latest('id')
            ->paginate(20);
    }

    public function listForLawyer(User $lawyer): LengthAwarePaginator
    {
        return DraftingOrder::query()
            ->where(function ($query) use ($lawyer): void {
                $query->whereNull('assigned_lawyer_id')
                    ->orWhere('assigned_lawyer_id', $lawyer->id);
            })
            ->whereIn('status', [
                DraftingOrder::STATUS_AWAITING_REVIEW,
                DraftingOrder::STATUS_LAWYER_REVIEW,
                DraftingOrder::STATUS_APPROVED,
            ])
            ->with('versions')
            ->latest('id')
            ->paginate(20);
    }

    public function show(User $actor, DraftingOrder $order): DraftingOrder
    {
        $isOwner = $order->user_id === $actor->id;
        $isStaff = $actor->hasAnyRole(['admin', 'staff']);
        $isAssigned = $order->assigned_lawyer_id === $actor->id;
        $isOpenForReview = $order->assigned_lawyer_id === null
            && $order->status === DraftingOrder::STATUS_AWAITING_REVIEW;
        $canReview = $actor->hasRole('lawyer') && ($isAssigned || $isOpenForReview);

        if (! $isOwner && ! $isStaff && ! $canReview) {
            throw ApiException::forbidden('You cannot view this draft.');
        }

        return $order->load('versions');
    }

    /**
     * An advocate writes or edits the draft. This version is the only kind
     * that can be approved; AI output can never be labelled lawyer-approved.
     */
    public function submitLawyerVersion(DraftingOrder $order, User $lawyer, string $content, bool $approve): DraftingVersion
    {
        $this->assertLawyerAccess($order, $lawyer);

        if (! in_array($order->status, [
            DraftingOrder::STATUS_AWAITING_REVIEW,
            DraftingOrder::STATUS_LAWYER_REVIEW,
            DraftingOrder::STATUS_APPROVED,
        ], true)) {
            throw ApiException::conflict('This draft cannot be edited.', 'DRAFT_NOT_EDITABLE');
        }

        $content = trim($content);

        if ($content === '') {
            throw ApiException::validation('Draft content is required.', ['content' => ['Draft content is required.']]);
        }

        return DB::transaction(function () use ($order, $lawyer, $content, $approve): DraftingVersion {
            $locked = DraftingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $nextNumber = (int) $locked->versions()->max('version_number') + 1;
            $path = sprintf('users/%d/drafts/%s/lawyer-v%d.txt', $locked->user_id, $locked->public_id, $nextNumber);

            Storage::disk((string) config('document.disk', 'private'))->put($path, $content, 'private');

            $version = DraftingVersion::query()->create([
                'order_id' => $locked->id,
                'version_number' => $nextNumber,
                'author_role' => DraftingVersion::AUTHOR_LAWYER,
                'author_id' => $lawyer->id,
                'content_path' => $path,
                'is_approved' => false,
                'metadata' => ['ai_generated' => false, 'advocate_approved' => false],
            ]);

            $locked->update([
                'status' => DraftingOrder::STATUS_LAWYER_REVIEW,
                'assigned_lawyer_id' => $lawyer->id,
            ]);

            if ($approve) {
                $this->approveVersion($locked, $version, $lawyer);
            }

            return $version->fresh();
        });
    }

    public function approveVersion(DraftingOrder $order, DraftingVersion $version, User $lawyer): DraftingVersion
    {
        $this->assertLawyerAccess($order, $lawyer);

        if ($version->order_id !== $order->id) {
            throw ApiException::notFound('Draft version not found.');
        }

        if ($version->author_role !== DraftingVersion::AUTHOR_LAWYER) {
            throw ApiException::conflict('Only an advocate-authored draft can be approved.', 'AI_DRAFT_CANNOT_BE_APPROVED');
        }

        $version->update([
            'is_approved' => true,
            'approved_by' => $lawyer->id,
            'approved_at' => now(),
            'metadata' => array_merge((array) ($version->metadata ?? []), ['advocate_approved' => true]),
        ]);

        $order->update([
            'status' => DraftingOrder::STATUS_APPROVED,
            'assigned_lawyer_id' => $lawyer->id,
            'approved_at' => now(),
        ]);

        $this->notifyCustomer(
            $order,
            'drafting.approved',
            'Draft approved by an advocate',
            'An advocate has approved your draft. You can now request delivery.',
        );

        return $version->fresh();
    }

    public function deliver(DraftingOrder $order, User $actor): DraftingOrder
    {
        if ($order->user_id !== $actor->id && ! $actor->hasAnyRole(['lawyer', 'admin', 'staff'])) {
            throw ApiException::forbidden('You cannot deliver this draft.');
        }

        if ($order->approvedVersion() === null) {
            throw ApiException::conflict('An advocate must approve the draft before delivery.', 'DRAFT_NOT_APPROVED');
        }

        $order->update([
            'status' => DraftingOrder::STATUS_DELIVERED,
            'delivered_at' => $order->delivered_at ?? now(),
        ]);

        $this->notifyCustomer(
            $order,
            'drafting.delivered',
            'Draft delivered',
            'Your advocate-approved draft has been delivered.',
        );

        return $order->fresh();
    }

    public function deliverable(DraftingOrder $order, User $customer): array
    {
        if ($order->user_id !== $customer->id) {
            throw ApiException::forbidden('This draft does not belong to you.');
        }

        $version = $order->approvedVersion();

        if ($version === null) {
            throw ApiException::conflict('An advocate must approve the draft before delivery.', 'DRAFT_NOT_APPROVED');
        }

        $path = (string) $version->content_path;
        $disk = Storage::disk((string) config('document.disk', 'private'));

        if (! $disk->exists($path)) {
            throw ApiException::notFound('The approved draft is no longer available.');
        }

        return [
            'version' => $version,
            'content' => (string) $disk->get($path),
        ];
    }

    public function signedDeliverableUrl(DraftingOrder $order, User $customer): string
    {
        $this->deliverable($order, $customer);

        return URL::temporarySignedRoute(
            'api.v1.drafting.deliverable-download',
            now()->addMinutes(10),
            ['order' => $order->public_id],
        );
    }

    public function cancel(User $actor, DraftingOrder $order, string $reason): DraftingOrder
    {
        if ($order->user_id !== $actor->id && ! $actor->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden('You cannot cancel this draft.');
        }

        if (in_array($order->status, [
            DraftingOrder::STATUS_CANCELLED,
            DraftingOrder::STATUS_REFUNDED,
            DraftingOrder::STATUS_COMPLETED,
        ], true)) {
            throw ApiException::conflict('This draft cannot be cancelled.', 'DRAFT_NOT_CANCELLABLE');
        }

        return DB::transaction(function () use ($order, $reason, $actor): DraftingOrder {
            $locked = DraftingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $refunded = $this->refundIfPaid($locked, $reason, $actor);

            $locked->update([
                'status' => $refunded ? DraftingOrder::STATUS_REFUNDED : DraftingOrder::STATUS_CANCELLED,
                'failure_reason' => $reason,
            ]);

            if (! $refunded) {
                $this->notifyCustomer(
                    $locked,
                    'drafting.cancelled',
                    'Draft cancelled',
                    'Your drafting request was cancelled.',
                );
            }

            return $locked->fresh();
        });
    }

    private function assertLawyerAccess(DraftingOrder $order, User $lawyer): void
    {
        if (! $lawyer->hasAnyRole(['lawyer'])) {
            throw ApiException::forbidden('Only an advocate can review or approve a draft.');
        }

        if ($order->assigned_lawyer_id !== null && $order->assigned_lawyer_id !== $lawyer->id) {
            throw ApiException::forbidden('This draft is assigned to another advocate.');
        }
    }

    private function refundIfPaid(DraftingOrder $order, string $reason, User $actor): bool
    {
        $serviceOrder = $order->serviceOrder;

        if ($serviceOrder === null || ! in_array($serviceOrder->status, [
            ServiceOrder::STATUS_PAID,
            ServiceOrder::STATUS_IN_PROGRESS,
            ServiceOrder::STATUS_DELIVERED,
        ], true)) {
            return false;
        }

        $payment = Payment::query()
            ->where('service_order_id', $serviceOrder->id)
            ->where('status', 'captured')
            ->latest('id')
            ->first();

        if ($payment === null) {
            return false;
        }

        $activeRefunds = Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', ['requested', 'approved', 'processing', 'completed']);

        if ((clone $activeRefunds)->exists()) {
            return false;
        }

        $amount = (int) $payment->total_minor - (int) (clone $activeRefunds)->sum('amount_minor');

        if ($amount <= 0) {
            return false;
        }

        $this->paymentService->refund($payment, $amount, $reason, $actor);

        return true;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function notifyCustomer(
        DraftingOrder $order,
        string $eventType,
        string $title,
        string $body,
        array $metadata = [],
    ): void {
        $customer = $order->user;

        if ($customer === null) {
            return;
        }

        $this->notificationService->notify(
            $customer,
            $eventType,
            $title,
            $body,
            array_merge(['drafting_order_public_id' => $order->public_id], $metadata),
        );
    }

    /**
     * @param  array<string, mixed>  $generated
     */
    private function logUsage(
        DraftingOrder $order,
        string $status,
        array $generated,
        int $promptTokens,
        int $completionTokens,
        float $startedAt,
        ?string $error = null,
    ): void {
        AiUsageLog::query()->create([
            'user_id' => $order->user_id,
            'request_id' => 'drafting:'.$order->id,
            'provider' => (string) config('ai.provider', 'openai_compatible'),
            'model' => (string) config('ai.model', 'gpt-4o-mini'),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'cost_minor' => (int) ($generated['cost_minor'] ?? 0),
            'status' => $status,
            'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            'error' => $error,
            'metadata' => ['order_public_id' => $order->public_id],
        ]);
    }

    private function buildPrompt(DraftingOrder $order): string
    {
        $lines = ['Draft a '.$order->draft_type.' for a user in India.', 'Use only the details provided below.'];

        foreach ((array) ($order->inputs ?? []) as $key => $value) {
            if (is_scalar($value)) {
                $lines[] = $key.': '.(string) $value;
            }
        }

        return implode("\n", $lines);
    }

    private function systemPrompt(string $language): string
    {
        $languageName = $language === 'hi' ? 'Hindi' : 'English';

        return implode("\n", [
            'You prepare legal drafting drafts for an advocate to review.',
            'You are NOT an advocate. Never claim human review, approval or validation.',
            'Do not invent facts, section numbers, case names or citations.',
            'Include a clear note that an advocate must review the draft before it is delivered or relied upon.',
            'Answer in '.$languageName.'.',
        ]);
    }
}
