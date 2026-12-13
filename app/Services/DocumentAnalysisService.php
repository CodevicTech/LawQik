<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\ProcessDocumentAnalysis;
use App\Models\AiUsageLog;
use App\Models\Attachment;
use App\Models\DocumentAnalysisOrder;
use App\Models\DocumentAnalysisResult;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class DocumentAnalysisService
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly PaymentService $paymentService,
        private readonly ServiceFeeService $serviceFeeService,
        private readonly DocumentExtractionAdapter $extractionAdapter,
        private readonly AiProvider $provider,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * @return array{order: DocumentAnalysisOrder, payment: Payment, checkout: array<string, mixed>}
     */
    public function createOrder(
        User $customer,
        Attachment $attachment,
        string $language,
        bool $lawyerReviewRequested,
        ?string $couponCode = null,
    ): array {
        if ($attachment->uploaded_by !== $customer->id) {
            throw ApiException::forbidden('This document does not belong to you.');
        }

        if (! in_array((string) $attachment->mime_type, (array) config('document_analysis.allowed_mimes', []), true)) {
            throw ApiException::validation('Only PDF, JPG and PNG documents can be analysed.', ['file' => ['Unsupported file type.']]);
        }

        $serviceType = $lawyerReviewRequested ? 'document_analysis_review' : 'document_analysis';
        $quote = $this->serviceFeeService->quote($serviceType);

        $serviceOrder = $this->checkoutService->createServiceOrder($customer, $serviceType, [
            'amount_minor' => $quote['base_minor'],
            'tax_minor' => $quote['tax_minor'],
            'total_minor' => $quote['total_minor'],
            'currency' => $quote['currency'],
            'platform_commission_minor' => $quote['platform_commission_minor'],
            'lawyer_payout_minor' => $quote['lawyer_payout_minor'],
            'price_snapshot' => $quote['price_snapshot'],
        ], [
            'attachment_public_id' => $attachment->public_id,
            'language' => $language,
            'lawyer_review_requested' => $lawyerReviewRequested,
        ]);

        $order = DocumentAnalysisOrder::query()->create([
            'user_id' => $customer->id,
            'attachment_id' => $attachment->id,
            'service_order_id' => $serviceOrder->id,
            'language' => $language === 'hi' ? 'hi' : 'en',
            'lawyer_review_requested' => $lawyerReviewRequested,
            'status' => DocumentAnalysisOrder::STATUS_PENDING_PAYMENT,
        ]);

        $paymentResult = $this->paymentService->createOrderForServiceOrder(
            $customer,
            $serviceOrder,
            null,
            $couponCode,
        );

        return [
            'order' => $order->fresh(),
            'payment' => $paymentResult['payment'],
            'checkout' => $paymentResult['checkout'],
        ];
    }

    public function activate(DocumentAnalysisOrder $order): DocumentAnalysisOrder
    {
        if ($order->status !== DocumentAnalysisOrder::STATUS_PENDING_PAYMENT) {
            return $order;
        }

        $order->update(['status' => DocumentAnalysisOrder::STATUS_PROCESSING]);
        $this->notifyCustomer(
            $order,
            'document_analysis.processing',
            'Analysis started',
            'Your document analysis is being processed.',
        );
        ProcessDocumentAnalysis::dispatch($order->id);

        return $order->fresh();
    }

    public function process(DocumentAnalysisOrder $order): DocumentAnalysisOrder
    {
        if ($order->status !== DocumentAnalysisOrder::STATUS_PROCESSING) {
            return $order;
        }

        $extraction = $this->extractionAdapter->extract($order->attachment);

        if ($extraction['status'] !== 'success') {
            $order->update([
                'status' => DocumentAnalysisOrder::STATUS_EXTRACTION_FAILED,
                'failure_reason' => $extraction['error'] ?? 'The document could not be read.',
            ]);
            $this->notifyCustomer(
                $order,
                'document_analysis.failed',
                'Analysis could not be completed',
                'Your document could not be read. No analysis was generated.',
            );

            return $order->fresh();
        }

        $startedAt = microtime(true);

        try {
            $generated = $this->provider->answer(
                $this->systemPrompt((string) $order->language),
                mb_substr($extraction['text'], 0, 12000),
                (string) $order->language,
            );
        } catch (ApiException $exception) {
            $order->update([
                'status' => DocumentAnalysisOrder::STATUS_ANALYSIS_FAILED,
                'failure_reason' => $exception->getMessage(),
            ]);

            AiUsageLog::query()->create([
                'user_id' => $order->user_id,
                'request_id' => 'document_analysis:'.$order->id,
                'provider' => (string) config('ai.provider', 'openai_compatible'),
                'model' => (string) config('ai.model', 'gpt-4o-mini'),
                'status' => AiUsageLog::STATUS_FAILED,
                'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => $exception->getMessage(),
                'metadata' => ['order_public_id' => $order->public_id],
            ]);

            $this->notifyCustomer(
                $order,
                'document_analysis.failed',
                'Analysis could not be completed',
                'The analysis service could not analyse your document. Please try again.',
            );

            return $order->fresh();
        }

        $parsed = $this->parseAnalysis($generated['text']);

        if ($parsed === null) {
            $order->update([
                'status' => DocumentAnalysisOrder::STATUS_ANALYSIS_FAILED,
                'failure_reason' => 'The analysis service returned an unusable response. No analysis was generated.',
            ]);

            AiUsageLog::query()->create([
                'user_id' => $order->user_id,
                'request_id' => 'document_analysis:'.$order->id,
                'provider' => (string) config('ai.provider', 'openai_compatible'),
                'model' => (string) config('ai.model', 'gpt-4o-mini'),
                'status' => AiUsageLog::STATUS_FAILED,
                'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => 'Unusable AI response.',
                'metadata' => ['order_public_id' => $order->public_id],
            ]);
            $this->notifyCustomer(
                $order,
                'document_analysis.failed',
                'Analysis could not be completed',
                'The analysis service returned an unusable response. No analysis was generated.',
            );

            return $order->fresh();
        }

        $path = sprintf(
            'users/%d/analysis/%s/extracted.txt',
            $order->user_id,
            $order->public_id,
        );
        Storage::disk((string) config('document.disk', 'private'))->put($path, $extraction['text'], 'private');

        AiUsageLog::query()->create([
            'user_id' => $order->user_id,
            'request_id' => 'document_analysis:'.$order->id,
            'provider' => (string) config('ai.provider', 'openai_compatible'),
            'model' => (string) config('ai.model', 'gpt-4o-mini'),
            'prompt_tokens' => (int) $generated['prompt_tokens'],
            'completion_tokens' => (int) $generated['completion_tokens'],
            'cost_minor' => (int) $generated['cost_minor'],
            'status' => AiUsageLog::STATUS_SUCCESS,
            'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            'metadata' => ['order_public_id' => $order->public_id],
        ]);

        DB::transaction(function () use ($order, $parsed, $path, $extraction): void {
            DocumentAnalysisResult::query()->create([
                'order_id' => $order->id,
                'classification' => $parsed['classification'],
                'parties' => $parsed['parties'],
                'dates' => $parsed['dates'],
                'clauses' => $parsed['clauses'],
                'provisions' => $parsed['provisions'],
                'risks' => $parsed['risks'],
                'missing_information' => $parsed['missing_information'],
                'next_steps' => $parsed['next_steps'],
                'language' => $order->language,
                'extracted_text_path' => $path,
                'advocate_reviewed' => false,
                'metadata' => [
                    'ai_generated' => true,
                    'advocate_approved' => false,
                    'extraction' => $extraction['metadata'],
                ],
            ]);

            $order->update([
                'status' => DocumentAnalysisOrder::STATUS_COMPLETED,
                'completed_at' => now(),
                'retention_until' => now()->addDays((int) config('document_analysis.retention_days', 90)),
            ]);
        });

        $this->notifyCustomer(
            $order,
            'document_analysis.completed',
            'Analysis ready',
            'Your document analysis is ready to view.',
        );

        return $order->fresh();
    }

    /**
     * @return LengthAwarePaginator<DocumentAnalysisOrder>
     */
    public function listForUser(User $customer): LengthAwarePaginator
    {
        return DocumentAnalysisOrder::query()
            ->where('user_id', $customer->id)
            ->with('result')
            ->latest('id')
            ->paginate(20);
    }

    /**
     * Advocate queue: analyses with a completed report and advocate review
     * requested, unclaimed or assigned to the signed-in advocate.
     *
     * @return LengthAwarePaginator<DocumentAnalysisOrder>
     */
    public function listForLawyer(User $lawyer): LengthAwarePaginator
    {
        return DocumentAnalysisOrder::query()
            ->where('lawyer_review_requested', true)
            ->where(function ($query) use ($lawyer): void {
                $query->whereNull('assigned_lawyer_id')
                    ->orWhere('assigned_lawyer_id', $lawyer->id);
            })
            ->whereHas('result')
            ->with(['result', 'attachment'])
            ->latest('id')
            ->paginate(20);
    }

    public function show(User $customer, DocumentAnalysisOrder $order): DocumentAnalysisOrder
    {
        if ($order->user_id !== $customer->id) {
            throw ApiException::forbidden('This analysis does not belong to you.');
        }

        return $order->load(['result', 'attachment']);
    }

    /**
     * Advocate review is an explicit human action. AI output is never marked
     * as approved merely because it was generated successfully.
     */
    public function markAdvocateReviewed(DocumentAnalysisOrder $order, User $advocate): DocumentAnalysisResult
    {
        if (! $advocate->hasAnyRole(['lawyer'])) {
            throw ApiException::forbidden('Only an advocate can review a document analysis.');
        }

        $result = $order->result;

        if ($result === null) {
            throw ApiException::conflict('There is no analysis to review yet.', 'ANALYSIS_NOT_READY');
        }

        if ($order->assigned_lawyer_id !== null && $order->assigned_lawyer_id !== $advocate->id) {
            throw ApiException::forbidden('This analysis is assigned to another advocate.');
        }

        $result->update([
            'advocate_reviewed' => true,
            'advocate_reviewed_by' => $advocate->id,
            'advocate_reviewed_at' => now(),
            'metadata' => array_merge((array) ($result->metadata ?? []), [
                'advocate_approved' => true,
                'review_note' => 'An advocate reviewed this analysis.',
            ]),
        ]);

        $order->update(['assigned_lawyer_id' => $advocate->id]);
        $this->notifyCustomer(
            $order,
            'document_analysis.reviewed',
            'Analysis reviewed',
            'An advocate has reviewed your document analysis.',
        );

        return $result->fresh();
    }

    public function signedReportUrl(DocumentAnalysisOrder $order): string
    {
        $result = $order->result;

        if ($result === null || ! $result->extracted_text_path) {
            throw ApiException::notFound('No report is available for this analysis.');
        }

        return URL::temporarySignedRoute(
            'api.v1.document-analysis.report-download',
            now()->addMinutes(10),
            ['order' => $order->public_id],
        );
    }

    public function deleteReport(DocumentAnalysisOrder $order): void
    {
        $result = $order->result;

        if ($result === null) {
            return;
        }

        if ($result->extracted_text_path) {
            Storage::disk((string) config('document.disk', 'private'))->delete($result->extracted_text_path);
        }

        $result->update([
            'extracted_text_path' => null,
            'metadata' => array_merge((array) ($result->metadata ?? []), ['report_deleted' => true]),
        ]);
    }

    public function cancel(User $actor, DocumentAnalysisOrder $order, string $reason): DocumentAnalysisOrder
    {
        if ($order->user_id !== $actor->id && ! $actor->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden('You cannot cancel this analysis.');
        }

        if (in_array($order->status, [
            DocumentAnalysisOrder::STATUS_CANCELLED,
            DocumentAnalysisOrder::STATUS_REFUNDED,
        ], true)) {
            throw ApiException::conflict('This analysis cannot be cancelled.', 'ANALYSIS_NOT_CANCELLABLE');
        }

        return DB::transaction(function () use ($order, $reason, $actor): DocumentAnalysisOrder {
            $locked = DocumentAnalysisOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $refunded = $this->refundIfPaid($locked, $reason, $actor);

            if ($refunded) {
                $this->deleteReport($locked);
            }

            $locked->update([
                'status' => $refunded ? DocumentAnalysisOrder::STATUS_REFUNDED : DocumentAnalysisOrder::STATUS_CANCELLED,
                'failure_reason' => $reason,
            ]);

            if (! $refunded) {
                $this->notifyCustomer(
                    $locked,
                    'document_analysis.cancelled',
                    'Analysis cancelled',
                    'Your document analysis request was cancelled.',
                );
            }

            return $locked->fresh();
        });
    }

    public function pruneExpiredReports(): int
    {
        $expiredOrders = DocumentAnalysisOrder::query()
            ->whereNotNull('retention_until')
            ->where('retention_until', '<=', now())
            ->with('result')
            ->get();

        foreach ($expiredOrders as $order) {
            $this->deleteReport($order);
            $order->update(['retention_until' => null]);
        }

        return $expiredOrders->count();
    }

    private function refundIfPaid(DocumentAnalysisOrder $order, string $reason, User $actor): bool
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

        $alreadyRefunded = (int) (clone $activeRefunds)->sum('amount_minor');
        $amount = (int) $payment->total_minor - $alreadyRefunded;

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
        DocumentAnalysisOrder $order,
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
            array_merge(['document_analysis_order_public_id' => $order->public_id], $metadata),
        );
    }

    private function systemPrompt(string $language): string
    {
        $languageName = $language === 'hi' ? 'Hindi' : 'English';

        return implode("\n", [
            'You analyse legal documents and return ONLY valid JSON.',
            'Required keys: classification (string), parties, dates, clauses, provisions, risks, missing_information, next_steps (arrays of strings).',
            'Never invent facts, section numbers, case names or judgments. Only use information present in the document text.',
            'This is AI-generated analysis, not advocate advice. Do not claim any human review or approval.',
            'Answer in '.$languageName.'.',
        ]);
    }

    /**
     * @return array{
     *     classification: string,
     *     parties: array<int, mixed>,
     *     dates: array<int, mixed>,
     *     clauses: array<int, mixed>,
     *     provisions: array<int, mixed>,
     *     risks: array<int, mixed>,
     *     missing_information: array<int, mixed>,
     *     next_steps: array<int, mixed>
     * }|null
     */
    private function parseAnalysis(string $text): ?array
    {
        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            return null;
        }

        $classification = trim((string) ($decoded['classification'] ?? ''));

        if ($classification === '') {
            return null;
        }

        $result = ['classification' => $classification];

        foreach (['parties', 'dates', 'clauses', 'provisions', 'risks', 'missing_information', 'next_steps'] as $key) {
            $value = $decoded[$key] ?? [];
            $result[$key] = is_array($value) ? array_values($value) : [$value];
        }

        return $result;
    }
}
