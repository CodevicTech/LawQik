<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\AssignmentStatusUpdated;
use App\Events\CallSignaling;
use App\Events\ConsultationAccepted;
use App\Events\ConsultationStatusChanged;
use App\Events\MessageSent;
use App\Events\OfferReceived;
use App\Events\OfferTaken;
use App\Exceptions\ApiException;
use App\Jobs\AssignConsultation;
use App\Jobs\ExpireConsultationOffer;
use App\Models\Attachment;
use App\Models\CallParticipant;
use App\Models\CallSession;
use App\Models\CancellationPolicy;
use App\Models\Consultation;
use App\Models\ConsultationCancellation;
use App\Models\ConsultationEvent;
use App\Models\ConsultationExcludedLawyer;
use App\Models\ConsultationMessage;
use App\Models\ConsultationNote;
use App\Models\ConsultationOffer;
use App\Models\ConsultationPackage;
use App\Models\ConsultationReview;
use App\Models\ConsultationType;
use App\Models\ConsultationWaitRequest;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerAvailability;
use App\Models\LawyerAvailabilityOverride;
use App\Models\LawyerBusySlot;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\PriceQuote;
use App\Models\Refund;
use App\Models\ServiceFee;
use App\Models\User;
use App\Support\LocalDemo;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConsultationService
{
    private const ACTIVE_ASSIGNMENT_STATUSES = ['awaiting_assignment', 'offer_sent', 'waiting_customer_decision'];

    private const TERMINAL_CONSULTATION_STATUSES = ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'];

    private const MESSAGE_DEDUPE_TTL_SECONDS = 86400;

    public function __construct(
        private readonly PricingService $pricingService,
        private readonly NotificationService $notificationService,
        private readonly LedgerService $ledgerService,
        private readonly Container $container,
        private readonly AvailabilityService $availabilityService,
        private readonly AssignmentSettingsService $assignmentSettings,
    ) {}

    private function maxAttempts(): int
    {
        return max(1, $this->assignmentSettings->int(
            'assignment.max_attempts',
            (int) config('consultation.assignment.max_attempts', (int) config('consultation.max_offers_per_consultation', 5)),
        ));
    }

    private function lawyerResponseTimeoutSeconds(): int
    {
        return max(1, $this->assignmentSettings->int(
            'assignment.lawyer_response_timeout_seconds',
            (int) config('consultation.assignment.lawyer_response_timeout_seconds', (int) config('consultation.offer_ttl_seconds', 30)),
        ));
    }

    private function customerWaitTimeoutSeconds(): int
    {
        return max(1, $this->assignmentSettings->int(
            'assignment.customer_wait_timeout_seconds',
            (int) config('consultation.assignment.customer_wait_timeout_seconds', (int) config('consultation.wait_decision_ttl_seconds', 45)),
        ));
    }

    private function autoReassignEnabled(): bool
    {
        return $this->assignmentSettings->bool(
            'assignment.auto_reassign_enabled',
            (bool) config('consultation.assignment.auto_reassign_enabled', true),
        );
    }

    private function assignmentPriority(): int
    {
        return $this->assignmentSettings->int(
            'assignment.priority',
            (int) config('consultation.assignment.priority', 0),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function refundRules(): array
    {
        /** @var array<string, mixed> $rules */
        $rules = $this->assignmentSettings->json(
            'assignment.refund_rules',
            (array) config('consultation.assignment.refund_rules', []),
        );

        return $rules;
    }

    private function shouldRefundFailedAssignment(): bool
    {
        $rules = $this->refundRules();

        foreach (['refund_on_assignment_failure', 'refund_on_failure', 'full_refund_on_failure'] as $key) {
            if (array_key_exists($key, $rules)) {
                return (bool) $rules[$key];
            }
        }

        if (array_key_exists('failed_assignment_refund_bps', $rules)) {
            return (int) $rules['failed_assignment_refund_bps'] > 0;
        }

        return true;
    }

    /**
     * @return array{refund_minor: int, fee_minor: int, rate_bps: int}
     */
    private function assignmentFailureRefundTerms(int $paidMinor): array
    {
        $rules = $this->refundRules();
        $rawRate = $rules['failed_assignment_refund_bps'] ?? $rules['refund_rate_bps'] ?? 10000;
        $rateBps = max(0, min(10000, (int) $rawRate));
        $feeMinor = max(0, (int) ($rules['fee_minor'] ?? 0));
        $refundMinor = max(0, min($paidMinor, (int) round($paidMinor * $rateBps / 10000) - $feeMinor));

        return [
            'refund_minor' => $refundMinor,
            'fee_minor' => $feeMinor,
            'rate_bps' => $rateBps,
        ];
    }

    private function dispatchAssignment(Consultation $consultation, bool $gateOnAutoReassign = true): void
    {
        if ($consultation->requiresAdminAssignment() || ($gateOnAutoReassign && ! $this->autoReassignEnabled())) {
            return;
        }

        $job = new AssignConsultation($consultation->id);

        if (app()->runningUnitTests()) {
            dispatch($job);

            return;
        }

        DB::afterCommit(static function () use ($job): void {
            if (FastDispatch::enabled()) {
                try {
                    dispatch((clone $job)->onConnection('dispatch_redis')->onQueue('lawqik-assignments'));

                    return;
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
            dispatch($job);
        });
    }

    /**
     * @return array{refund_rate_bps: int, fee_minor: int}
     */
    private function cancellationPolicyTerms(Consultation $consultation): array
    {
        $noticeHours = 0.0;
        if ($consultation->scheduled_at !== null) {
            $noticeHours = max(0.0, now()->diffInHours($consultation->scheduled_at, false));
        }

        $specificity = [
            'subcategory' => 4,
            'consultation_type' => 3,
            'category' => 2,
            'global' => 1,
        ];

        $policies = CancellationPolicy::query()
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn (Builder $query): Builder => $query->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->get()
            ->filter(function (CancellationPolicy $policy) use ($consultation): bool {
                $scopeId = match ($policy->scope_type) {
                    'subcategory' => $consultation->subcategory_id,
                    'consultation_type' => $consultation->consultation_type_id,
                    'category' => $consultation->category_id,
                    'global' => null,
                    default => null,
                };

                return $policy->scope_type === 'global'
                    || ($scopeId !== null && (int) $policy->scope_id === $scopeId);
            })
            ->sort(function (CancellationPolicy $left, CancellationPolicy $right) use ($specificity): int {
                $byScope = ($specificity[$right->scope_type] ?? 0) <=> ($specificity[$left->scope_type] ?? 0);

                return $byScope !== 0
                    ? $byScope
                    : ((int) $right->hours_before <=> (int) $left->hours_before);
            })
            ->values();

        $eligible = $policies->filter(fn (CancellationPolicy $policy): bool => (int) $policy->hours_before <= $noticeHours);
        $policy = ($eligible->isNotEmpty() ? $eligible : $policies)->first();

        if ($policy === null) {
            return ['refund_rate_bps' => 10000, 'fee_minor' => 0];
        }

        return [
            'refund_rate_bps' => (int) $policy->refund_rate_bps,
            'fee_minor' => max(0, (int) $policy->fee_minor),
        ];
    }

    /**
     * @return array{fee_minor: int, refund_minor: int, rate_bps: int}
     */
    private function refundTerms(Consultation $consultation, int $paidMinor): array
    {
        $terms = $this->cancellationPolicyTerms($consultation);
        $rateBps = max(0, min(10000, $terms['refund_rate_bps']));
        $feeMinor = $terms['fee_minor'];
        $refundMinor = max(0, min($paidMinor, (int) round($paidMinor * $rateBps / 10000) - $feeMinor));

        return [
            'fee_minor' => $feeMinor,
            'refund_minor' => $refundMinor,
            'rate_bps' => $rateBps,
        ];
    }

    private function hasActiveRefund(Payment $payment): bool
    {
        return Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', ['requested', 'approved', 'processing', 'completed'])
            ->exists();
    }

    private function refundCapturedPayment(
        Consultation $consultation,
        int $amountMinor,
        string $reason,
        ?User $actor,
    ): ?Refund {
        if ($amountMinor <= 0) {
            return null;
        }

        $payment = $consultation->payments()->where('status', 'captured')->latest('id')->first();
        if ($payment === null || $payment->total_minor === 0 || $this->hasActiveRefund($payment)) {
            return null;
        }

        /** @var PaymentService $paymentService */
        $paymentService = $this->container->make(PaymentService::class);

        return $paymentService->refund($payment, min($amountMinor, (int) $payment->total_minor), $reason, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAppointment(User $customer, array $data): Consultation
    {
        $type = ConsultationType::query()->where('code', $data['consultation_type_code'])->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->findOrFail($data['subcategory_id']);
        $lawyer = LawyerProfile::query()->findOrFail($data['lawyer_profile_id']);

        if (LocalDemo::customer($customer) && $lawyer->user->email !== LocalDemo::LAWYER) {
            throw ApiException::validation('Select Checkout Demo Lawyer for this demo appointment.');
        }

        if ($lawyer->verification_status !== 'approved' || ! $lawyer->is_active) {
            throw ApiException::conflict('The selected lawyer is not available.', 'LAWYER_NOT_VERIFIED');
        }

        $durationMinutes = (int) ($data['duration_minutes'] ?? $type->initial_minutes);

        if (! ConsultationPackage::isAllowedDuration($durationMinutes)) {
            throw ApiException::validation(
                'Consultations are only available in 15, 30 or 45 minute sessions.',
                ['duration_minutes' => ['The duration must be 15, 30 or 45 minutes.']],
            );
        }

        if (! in_array($type->code, $lawyer->consultation_modes ?? ['chat', 'voice', 'video'], true)) {
            throw ApiException::conflict('The advocate does not offer this consultation mode.', 'LAWYER_MODE_UNAVAILABLE');
        }

        if ((LawyerAvailability::where('lawyer_profile_id', $lawyer->id)->exists()
            || LawyerAvailabilityOverride::where('lawyer_profile_id', $lawyer->id)->where('date', CarbonImmutable::parse($data['scheduled_at'])->setTimezone('Asia/Kolkata')->toDateString())->exists())
            && ! $this->availabilityService->isAvailable($lawyer, CarbonImmutable::parse($data['scheduled_at']), $durationMinutes)) {
            throw ApiException::conflict('Choose a time within this lawyer’s working hours.', 'APPOINTMENT_SLOT_UNAVAILABLE');
        }

        $documentReview = $this->documentReview($data);
        if ($documentReview !== null && ! $lawyer->offers(CatalogService::documentPreference($documentReview['type'], $subcategory->id))) {
            throw ApiException::conflict('This lawyer does not offer that document review.', 'LAWYER_SERVICE_UNAVAILABLE');
        }
        $quote = $this->pricingService->quote(
            $customer,
            $type->code,
            $subcategory->id,
            $durationMinutes,
            $lawyer->id,
            documentReview: $documentReview,
        );

        return DB::transaction(function () use ($customer, $type, $subcategory, $lawyer, $quote, $data, $durationMinutes): Consultation {
            LawyerProfile::query()->lockForUpdate()->findOrFail($lawyer->id);
            $this->assertAppointmentSlotIsFree($lawyer->id, (string) $data['scheduled_at'], $durationMinutes);
            $consultation = $this->createConsultation($customer, $type, $subcategory, $quote, [
                'mode' => 'appointment',
                'status' => 'pending_payment',
                'lawyer_profile_id' => $lawyer->id,
                'scheduled_at' => $data['scheduled_at'],
                'metadata' => ['notes' => $data['notes'] ?? null, 'document_pages' => $data['document_pages'] ?? null],
            ]);

            $this->recordEvent($consultation, 'customer', $customer->id, 'created', null, 'pending_payment');

            return $consultation->load(['consultationType', 'subcategory', 'lawyerProfile']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createInstant(User $customer, array $data): Consultation
    {
        $freeChat = (bool) ($data['free_chat'] ?? false);
        if ($freeChat && (isset($data['custom_service']) || isset($data['document_pages']))) {
            throw ApiException::validation('Choose a paid service or free chat separately.');
        }
        if ($freeChat) {
            $data['consultation_type_code'] = 'chat';
            $data['duration_minutes'] = 15;
        }
        $customService = null;
        if (isset($data['custom_service'])) {
            $customService = ServiceFee::query()->customCatalogue()->where('public_id', $data['custom_service'])->firstOrFail();
            $serviceForm = $customService->catalogueEntry();
            if (($data['service_form_revision'] ?? null) !== $serviceForm['form_revision']) {
                throw ApiException::conflict('The service form has changed. Reopen the service to see the latest fields.', 'SERVICE_FORM_CHANGED');
            }
            $fields = $serviceForm['fields'];
            $submitted = $data['service_answers'] ?? [];
            $notes = [$customService->title];
            foreach ($fields as $index => $field) {
                $answer = trim($submitted[$index] ?? '');
                if ($answer === '' && ! empty($field['required'])) {
                    throw ApiException::validation('Fill in '.$field['label'].'.');
                }
                $valid = match ($field['input'] ?? null) {
                    'state' => in_array($answer, $field['options'], true),
                    'tel' => preg_match('/^\+?[0-9][0-9 ()-]{8,19}$/D', $answer) === 1
                        && in_array(strlen(preg_replace('/\D/', '', $answer)), range(10, 15), true),
                    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $answer) === 1
                        && checkdate((int) substr($answer, 5, 2), (int) substr($answer, 8, 2), (int) substr($answer, 0, 4)),
                    'time' => preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $answer) === 1,
                    default => true,
                };
                if ($answer !== '' && ! $valid) {
                    throw ApiException::validation('Enter a valid value for '.$field['label'].'.');
                }
                if ($answer !== '') {
                    $notes[] = $field['label'].":\n".$answer;
                    $data['order_answers'][] = ['label' => $field['label'], 'value' => $answer];
                }
            }
            $data['notes'] = implode("\n\n", $notes);
            $data['consultation_type_code'] = 'chat';
            $data['duration_minutes'] = 30;
            $data['subcategory_id'] = $customService->subcategory_id;
        }
        $type = ConsultationType::query()->where('code', $data['consultation_type_code'])->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->findOrFail($data['subcategory_id']);

        $durationMinutes = (int) ($data['duration_minutes'] ?? $type->initial_minutes);

        if (! ConsultationPackage::isAllowedDuration($durationMinutes)) {
            throw ApiException::validation(
                'Consultations are only available in 15, 30 or 45 minute sessions.',
                ['duration_minutes' => ['The duration must be 15, 30 or 45 minutes.']],
            );
        }

        $privateChat = isset($data['private_chat_total_minor']);
        $selectedId = isset($data['preferred_lawyer_profile_id']) ? (int) $data['preferred_lawyer_profile_id'] : null;
        if ($selectedId !== null) {
            $available = LawyerProfile::query()->whereKey($selectedId)
                ->where('verification_status', 'approved')->where('is_active', true)->where('accepts_instant', true)
                ->where(fn (Builder $q) => $q->whereNull('consultation_modes')->orWhereJsonContains('consultation_modes', $type->code))
                ->whereHas('expertise', fn (Builder $q) => $q->where('subcategory_id', $subcategory->id)->where('is_active', true))
                ->whereHas('presence', fn (Builder $q) => $q->where('status', 'online')->where('auto_assign_enabled', true)
                    ->whereColumn('current_load', '<', 'max_concurrent')
                    ->where('last_seen_at', '>=', now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90))))
                ->whereNotIn('user_id', DB::table('user_blocks')->select('blocked_id')->where('blocker_id', $customer->id))
                ->with('presence')->first();
            if (! $available || ! $this->availabilityService->canReceiveInstant($available, $type->code, $durationMinutes)) {
                throw ApiException::conflict('This lawyer is unavailable. Refresh the list and choose again.', 'LAWYER_UNAVAILABLE');
            }
        }
        $quote = $this->pricingService->quote(
            $customer,
            $type->code,
            $subcategory->id,
            $durationMinutes,
            lawyerProfileId: $selectedId,
            instant: ! $privateChat && ! isset($data['preferred_lawyer_profile_id']),
            documentReview: $this->documentReview($data),
            customService: $customService,
            freeChat: $freeChat,
        );

        if ($privateChat && (int) $data['private_chat_total_minor'] !== (int) $quote->total_minor) {
            throw ApiException::conflict('The chat fee changed. Review the new price before booking.', 'CHAT_PRICE_CHANGED');
        }

        $consultation = DB::transaction(function () use ($customer, $type, $subcategory, $quote, $data, $customService, $freeChat): Consultation {
            if ($freeChat) {
                User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                $openFreeChat = Consultation::query()->where('customer_id', $customer->id)
                    ->whereJsonContains('metadata->free_chat', true)->whereNotIn('status', self::TERMINAL_CONSULTATION_STATUSES)->exists();
                if ($openFreeChat) {
                    throw ApiException::conflict('Finish your open free chat before starting another.', 'FREE_CHAT_ALREADY_OPEN');
                }
            }
            $consultation = $this->createConsultation($customer, $type, $subcategory, $quote, [
                'mode' => 'instant',
                'status' => 'pending_payment',
                'metadata' => [
                    'state_id' => $data['state_id'] ?? null,
                    'city_id' => $data['city_id'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'document_pages' => $data['document_pages'] ?? null,
                    'preferred_lawyer_profile_id' => $data['preferred_lawyer_profile_id'] ?? null,
                    'private_chat' => isset($data['private_chat_total_minor']),
                    'custom_service_id' => $customService?->id,
                    'order_answers' => $data['order_answers'] ?? [],
                    'free_chat' => $freeChat,
                ],
            ]);

            $this->recordEvent($consultation, 'customer', $customer->id, 'created', null, 'pending_payment');
            if ($freeChat) {
                abort_if($consultation->requiresAdminAssignment(), 422);
                $this->transition($consultation, 'awaiting_assignment', 'system', null, 'pending_payment');
                $this->dispatchAssignment($consultation, false);
            }

            return $consultation->load(['consultationType', 'subcategory']);
        });

        return $consultation->refresh();
    }

    private function documentReview(array $data): ?array
    {
        if (! isset($data['document_pages'])) {
            return null;
        }
        $catalog = app(CatalogService::class);
        foreach ($catalog->documentTypes() as $type) {
            if ($type['name'] === ($data['document_type'] ?? null) && (int) $type['subcategory_id'] === (int) $data['subcategory_id']) {
                $pages = (int) $data['document_pages'];
                $band = $pages < 10 ? 0 : ($pages <= 20 ? 1 : 2);

                return [...$catalog->documentReviewPricing()[$band], 'pages' => $pages, 'type' => $type['name']];
            }
        }

        throw ApiException::validation('Choose an available document type.');
    }

    /**
     * Rejects a requested appointment before payment when the lawyer already
     * has a busy slot or another live appointment overlapping that window.
     */
    private function assertAppointmentSlotIsFree(int $lawyerProfileId, string $scheduledAt, int $durationMinutes, ?int $exceptId = null): void
    {
        $start = CarbonImmutable::parse($scheduledAt);
        if ($this->availabilityService->overlapsBooking($lawyerProfileId, $start, $start->addMinutes($durationMinutes), $exceptId)) {
            throw ApiException::conflict('That time is already booked. Please choose another slot.', 'APPOINTMENT_SLOT_UNAVAILABLE');
        }
    }

    /**
     * Called by the payment service after a successful capture.
     */
    public function activateAfterPayment(Consultation $consultation): void
    {
        if (! in_array($consultation->status, ['pending_payment'], true)) {
            return;
        }

        DB::transaction(function () use ($consultation): void {
            $consultation = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            if ($consultation->status !== 'pending_payment') {
                return;
            }
            if ($consultation->mode === 'appointment') {
                $consultation->update([
                    'metadata' => array_merge($consultation->metadata ?? [], [
                        'preferred_lawyer_profile_id' => $consultation->lawyer_profile_id,
                    ]),
                    'lawyer_profile_id' => null,
                    'expires_at' => now()->addMinutes(30)->min($consultation->scheduled_at),
                ]);
            }
            if ($consultation->mode === 'instant') {
                $consultation->update(['expires_at' => null, 'metadata' => [
                    ...($consultation->metadata ?? []), 'keep_waiting' => true,
                ]]);
            }
            $this->transition($consultation, 'awaiting_assignment', 'system', null, 'pending_payment');
            if ($consultation->requiresAdminAssignment()) {
                $business = (bool) data_get($consultation->price_snapshot, 'rules.custom_service.featured_business');
                $consultation->update([
                    'expires_at' => null,
                    'lawyer_profile_id' => null,
                    'metadata' => [...($consultation->metadata ?? []), 'manual_assignment' => true,
                        'business_callback_pending' => $business,
                        'business_callback_due_at' => $business ? now()->addHours(12)->toIso8601String() : null],
                ]);

                return;
            }
            $direct = $consultation->mode === 'instant' && data_get($consultation->metadata, 'preferred_lawyer_profile_id');
            $this->publishAssignmentStatus($consultation, 'searching', $direct
                ? 'Contacting your selected lawyer.'
                : 'Finding an expert lawyer.');
            $this->dispatchAssignment($consultation, false);
        });
    }

    public function alternatives(Consultation $order): Builder
    {
        return LawyerProfile::query()->where('verification_status', 'approved')
            ->where('is_active', true)->where('accepts_instant', true)
            ->where(fn (Builder $q) => $q->whereNull('instant_modes')
                ->orWhereJsonContains('instant_modes', $order->consultationType->code))
            ->where(fn (Builder $q) => $q->whereNull('consultation_modes')
                ->orWhereJsonContains('consultation_modes', $order->consultationType->code))
            ->whereHas('expertise', fn (Builder $q) => $q->where('subcategory_id', $order->subcategory_id)->where('is_active', true))
            ->whereNotIn('user_id', DB::table('user_blocks')->where('blocker_id', $order->customer_id)->select('blocked_id'))
            ->whereNotIn('id', $order->offers()->where('status', 'rejected')->select('lawyer_profile_id'))
            ->whereHas('presence', fn (Builder $q) => $q->where('status', 'online')->where('auto_assign_enabled', true)
                ->whereColumn('current_load', '<', 'max_concurrent')
                ->where('last_seen_at', '>=', now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90))));
    }

    public function canChangeAssignment(Consultation $row): bool
    {
        return $row->status === 'awaiting_assignment' && $row->mode === 'instant' && ! $row->requiresAdminAssignment()
            && data_get($row->metadata, 'keep_waiting') && ! $this->isDocumentSupport($row)
            && ! data_get($row->metadata, 'custom_service_id') && ! data_get($row->metadata, 'free_chat');
    }

    public function changeAssignment(User $customer, Consultation $order, array $input): void
    {
        DB::transaction(function () use ($customer, $order, $input): void {
            $row = Consultation::query()->lockForUpdate()->findOrFail($order->id);
            if ($row->customer_id !== $customer->id) {
                throw ApiException::forbidden();
            }
            if (! $this->canChangeAssignment($row)) {
                throw ApiException::conflict('Refresh the request to see its current status.', 'ASSIGNMENT_STALE');
            }
            $selected = data_get($row->metadata, 'preferred_lawyer_profile_id');
            if ($selected && $input['action'] !== 'retry' && ! data_get($row->metadata, 'declined')) {
                throw ApiException::conflict('This request is reserved for your selected lawyer.', 'DIRECT_BOOKING');
            }
            if ($input['action'] === 'choose') {
                $selected = (int) $input['lawyer_id'];
                if (! $this->alternatives($row)->whereKey($selected)->exists()) {
                    throw ApiException::conflict('That lawyer is no longer available.', 'LAWYER_UNAVAILABLE');
                }
            } elseif ($input['action'] === 'automatic') {
                $selected = null;
            } elseif (data_get($row->metadata, 'declined')) {
                throw ApiException::conflict('Please choose another lawyer.', 'LAWYER_DECLINED');
            }
            $row->update(['metadata' => [...$row->metadata, 'preferred_lawyer_profile_id' => $selected, 'declined' => false]]);
            $this->recordEvent($row, 'customer', $customer->id, 'assignment_choice', $row->status, $row->status, $input);
            $this->dispatchAssignment($row, false);
        });
    }

    public function assignNext(Consultation $consultation): ?ConsultationOffer
    {
        if ($consultation->status !== 'awaiting_assignment' || data_get($consultation->metadata, 'business_callback_pending')) {
            return null;
        }

        return DB::transaction(function () use ($consultation): ?ConsultationOffer {
            /** @var Consultation $locked */
            $locked = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if ($locked->requiresAdminAssignment() || data_get($locked->metadata, 'declined')) {
                return null;
            }
            if ($locked->status !== 'awaiting_assignment' || $locked->expires_at?->isPast()) {
                throw ApiException::conflict('This consultation is no longer awaiting assignment.', 'ASSIGNMENT_STALE');
            }

            $attempt = (int) $locked->assignment_attempts + 1;
            $persistent = (bool) data_get($locked->metadata, 'keep_waiting');
            if (! $persistent && $attempt > $this->maxAttempts()) {
                $this->markAssignmentFailed($locked, 'max_attempts_exceeded');

                return null;
            }

            $activeExclusions = ConsultationExcludedLawyer::query()
                ->where('consultation_id', $locked->id)
                ->where(fn (Builder $query): Builder => $query->whereNull('excluded_until')->orWhere('excluded_until', '>', now()))
                ->pluck('lawyer_profile_id')
                ->all();

            $previouslyOffered = ConsultationOffer::query()
                ->where('consultation_id', $locked->id)
                ->when($persistent, fn (Builder $query) => $query->where('status', '!=', 'expired'))
                ->pluck('lawyer_profile_id')
                ->all();

            $excluded = array_values(array_unique(array_merge($activeExclusions, $previouslyOffered)));
            $lastAttempts = $persistent && $attempt > 1
                ? $locked->offers()->orderBy('attempt_no')->pluck('attempt_no', 'lawyer_profile_id')->all()
                : [];
            $blockedUsers = DB::table('user_blocks')->where('blocker_id', $locked->customer_id)->pluck('blocked_id')->all();
            $appointment = $locked->mode === 'appointment';
            $preferred = (int) data_get($locked->metadata, 'preferred_lawyer_profile_id');
            $windowStart = $appointment ? CarbonImmutable::parse($locked->scheduled_at) : CarbonImmutable::now();
            $windowEnd = $windowStart->addMinutes(max(1, (int) $locked->expected_duration_minutes));

            $previous = LawyerProfile::query()->with('languages')->find(data_get($locked->metadata, 'callback_previous_lawyer'));
            $documentType = data_get($locked->price_snapshot, 'rules.document_review.type');
            $candidateQuery = LawyerProfile::query()
                ->when(LocalDemo::enabled(), fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->where('email', $locked->customer->email === LocalDemo::CUSTOMER ? '=' : '!=', LocalDemo::LAWYER)))
                ->when($preferred, fn (Builder $query) => $query->whereKey($preferred))
                ->with(['presence', 'user', 'languages', 'practiceState'])
                ->where('verification_status', 'approved')
                ->where('is_active', true)
                ->where(fn (Builder $query) => $query->where('accepts_instant', true)
                    ->when($appointment, fn (Builder $query) => $query->orWhereKey($preferred)))
                ->where(fn (Builder $query): Builder => $query->whereNull('consultation_modes')
                    ->orWhereJsonContains('consultation_modes', $locked->consultationType->code))
                ->whereNotIn('id', $excluded)
                ->when(data_get($locked->metadata, 'custom_service_id'), fn (Builder $query, int $serviceId) => $query->whereJsonContains('offered_service_ids', $serviceId))
                ->when(data_get($locked->metadata, 'free_chat'), fn (Builder $query) => $query->where(fn (Builder $offers) => $offers
                    ->whereNull('offered_service_ids')->orWhereJsonDoesntContain('offered_service_ids', 'disabled:free_chat')))
                ->when(is_string($documentType), fn (Builder $query) => $query->where(fn (Builder $offers) => $offers
                    ->whereNull('offered_service_ids')
                    ->orWhereJsonDoesntContain('offered_service_ids', 'disabled:'.CatalogService::documentPreference($documentType, $locked->subcategory_id))))
                ->whereHas('expertise', fn (Builder $query): Builder => $query
                    ->where('subcategory_id', $locked->subcategory_id)
                    ->where('is_active', true))
                ->when(! $appointment, fn (Builder $query) => $query->whereHas('presence', fn (Builder $query): Builder => $query
                    ->where('status', 'online')
                    ->where('auto_assign_enabled', true)
                    ->where('last_seen_at', '>=', now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90)))));

            $eligible = function (LawyerProfile $profile) use ($blockedUsers, $windowStart, $windowEnd, $appointment, $preferred, $locked): bool {
                $presence = $profile->presence;
                if (! $appointment) {
                    return ! in_array($profile->user_id, $blockedUsers, true)
                        && $this->availabilityService->canReceiveInstant($profile, $locked->consultationType->code, (int) $locked->expected_duration_minutes);
                }

                if ((! ($appointment && $profile->id === $preferred) && ($presence === null
                    || $presence->status !== 'online'
                    || ! $presence->auto_assign_enabled
                    || ! AvailabilityService::isFresh($presence)
                    || $presence->current_load >= $presence->max_concurrent))
                    || in_array($profile->user_id, $blockedUsers, true)) {
                    return false;
                }

                $hasSchedule = LawyerAvailability::query()
                    ->where('lawyer_profile_id', $profile->id)
                    ->exists();
                $hasOverride = LawyerAvailabilityOverride::query()
                    ->where('lawyer_profile_id', $profile->id)
                    ->where('date', $windowStart->copy()->setTimezone('Asia/Kolkata')->toDateString())
                    ->exists();

                if (($hasSchedule || $hasOverride) && ! $this->availabilityService->isAvailable($profile, $windowStart, (int) $locked->expected_duration_minutes)) {
                    return false;
                }

                return ! $this->availabilityService->overlapsBooking($profile->id, $windowStart, $windowEnd, $locked->id);
            };

            $fast = ! $appointment && ! $preferred && $persistent && FastDispatch::enabled();
            $shortlist = $fast ? app(FastDispatch::class)->candidates(
                (int) $locked->subcategory_id, $locked->customer->preferred_language,
            ) : [];
            $candidates = collect();
            if ($shortlist) {
                $candidates = (clone $candidateQuery)->whereIn('id', $shortlist)->get()->filter($eligible);
            }
            if ($candidates->isEmpty()) {
                $candidates = $candidateQuery->get()->filter($eligible);
            }
            $candidates = $candidates
                ->map(function (LawyerProfile $profile) use ($locked, $previous): array {
                    /** @var LawyerPresence $presence */
                    $presence = $profile->presence;
                    $score = (float) config('consultation.scoring.exact_subcategory', 40);

                    if ((int) data_get($locked->metadata ?? [], 'preferred_lawyer_profile_id') === $profile->id) {
                        $score += (float) config('consultation.scoring.preferred_lawyer', 100);
                    }

                    if ($profile->practice_state_id !== null
                        && data_get($locked->metadata ?? [], 'state_id') === $profile->practice_state_id) {
                        $score += (float) config('consultation.scoring.jurisdiction', 20);
                    }

                    if ($presence && $presence->current_load < $presence->max_concurrent) {
                        $score += (float) config('consultation.scoring.load', 10);
                    }

                    $score += min((float) config('consultation.scoring.rating', 8), (float) $profile->average_rating * 2);

                    if ($profile->avg_response_seconds <= 60) {
                        $score += (float) config('consultation.scoring.response_speed', 5);
                    }

                    if ($profile->languages->contains('language_code', $locked->customer->preferred_language)) {
                        $score += (float) config('consultation.scoring.language', 2);
                    }

                    $score += random_int(0, (int) config('consultation.scoring.jitter_max', 3));

                    return [
                        'profile' => $profile,
                        'callback_match' => $previous === null ? [] : [
                            $profile->languages->contains('language_code', $locked->customer->preferred_language) ? 0 : 1,
                            $profile->languages->pluck('language_code')->intersect($previous->languages->pluck('language_code'))->isNotEmpty() ? 0 : 1,
                            abs((int) $profile->experience_years - (int) $previous->experience_years),
                        ],
                        'score' => round($score, 2),
                        'priority' => (int) ($profile->getAttribute('priority') ?? $locked->priority),
                    ];
                })
                ->sort(function (array $left, array $right) use ($locked, $previous, $lastAttempts): int {
                    $rotation = ($lastAttempts[$left['profile']->id] ?? 0) <=> ($lastAttempts[$right['profile']->id] ?? 0);
                    if ($rotation !== 0) {
                        return $rotation;
                    }
                    if ($previous === null) {
                        $preferred = (int) data_get($locked->metadata, 'preferred_lawyer_profile_id');
                        $preference = (int) ($right['profile']->id === $preferred) <=> (int) ($left['profile']->id === $preferred);
                        if ($preference !== 0) {
                            return $preference;
                        }
                    }
                    $match = $left['callback_match'] <=> $right['callback_match'];
                    if ($match !== 0) {
                        return $match;
                    }
                    $byPriority = $right['priority'] <=> $left['priority'];

                    return $byPriority !== 0 ? $byPriority : ($right['score'] <=> $left['score']);
                })
                ->values();

            if ($candidates->isEmpty()) {
                return null;
            }

            /** @var array{profile: LawyerProfile, score: float, priority: int} $chosen */
            $chosen = $candidates->first();

            $this->transition($locked, 'offer_sent', 'system', null, 'awaiting_assignment');
            $updatedAttempts = Consultation::query()
                ->whereKey($locked->id)
                ->where('status', 'offer_sent')
                ->update(['assignment_attempts' => $attempt]);

            if ($updatedAttempts === 0) {
                throw ApiException::conflict('The consultation assignment changed concurrently.', 'ASSIGNMENT_STALE');
            }

            $locked->assignment_attempts = $attempt;

            $offer = ConsultationOffer::query()->create([
                'consultation_id' => $locked->id,
                'lawyer_profile_id' => $chosen['profile']->id,
                'attempt_no' => $attempt,
                'status' => 'offered',
                'score' => $chosen['score'],
                'offered_at' => now(),
                'expires_at' => $appointment
                    ? now()->addMinutes(5)->min($locked->expires_at)
                    : ($persistent && $preferred
                        ? now()->addDay()
                        : now()->addSeconds($fast
                            ? max(5, (int) config('consultation.fast_offer_ttl_seconds', 15))
                            : ((! $preferred && $persistent && config('consultation.automatic_offer_ttl_seconds') > 0)
                                ? (int) config('consultation.automatic_offer_ttl_seconds')
                                : $this->lawyerResponseTimeoutSeconds()))),
            ]);

            $this->recordEvent($locked, 'system', null, 'offer_sent', 'awaiting_assignment', 'offer_sent', [
                'offer_id' => $offer->id,
                'lawyer_profile_id' => $offer->lawyer_profile_id,
                'score' => $chosen['score'],
            ]);

            $payload = [
                'consultation_public_id' => $locked->public_id,
                'offer_id' => $offer->id,
                'subcategory_id' => $locked->subcategory_id,
                'mode' => $locked->mode,
                'consultation_type' => $locked->consultationType->code,
                'offered_at' => $offer->offered_at?->toIso8601String(),
                'expires_at' => $offer->expires_at?->toIso8601String(),
                'score' => $offer->score,
            ];

            if ($fast) {
                DB::afterCommit(static function () use ($offer): void {
                    app(FastDispatch::class)->mirrorOffer($offer);
                    rescue(fn () => ExpireConsultationOffer::dispatch($offer->id)
                        ->onConnection('dispatch_redis')->onQueue('lawqik-deadlines')->delay($offer->expires_at));
                });
            }
            event(new OfferReceived($offer->lawyer_profile_id, $payload));
            $this->publishStatus($locked, 'awaiting_assignment', 'offer_sent');
            $this->publishAssignmentStatus($locked, 'offering', 'A lawyer has been offered your request.');
            $this->notificationService->notify(
                $chosen['profile']->user,
                'offer.received',
                'New consultation offer',
                'You have a new consultation offer.',
                $payload,
            );
            if (config('services.fcm.project') && config('services.fcm.account')) {
                DB::afterCommit(function () use ($chosen, $payload): void {
                    try {
                        $this->notificationService->notify($chosen['profile']->user, 'offer.received',
                            'New consultation offer', 'Open LawQik to accept or decline.', $payload, channel: 'push');
                    } catch (\Throwable $error) {
                        report($error);
                    }
                });
            }

            return $offer;
        });
    }

    /**
     * @return array{consultation: Consultation, offer: ConsultationOffer}
     */
    public function respondOffer(User $lawyer, Consultation $consultation, ConsultationOffer $offer, string $decision, ?string $note): array
    {
        $profile = $lawyer->lawyerProfile;
        if ($profile === null || $profile->id !== $offer->lawyer_profile_id || $offer->consultation_id !== $consultation->id) {
            throw ApiException::forbidden('This offer does not belong to you.');
        }

        if ($offer->expires_at?->isPast() && $this->expireOffer($offer, 'timeout')) {
            throw ApiException::conflict('This offer has expired.', 'OFFER_EXPIRED');
        }

        $dispatch = app(FastDispatch::class);
        $lease = $decision === 'accept' ? $dispatch->claim($offer) : null;
        if ($lease === false) {
            if ($consultation->offers()->where('status', 'accepted')->exists()
                && $offer->fresh()?->status !== 'accepted') {
                throw ApiException::conflict('This consultation was taken.', 'OFFER_TAKEN');
            }
            if ($offer->fresh()?->status !== 'accepted') {
                throw ApiException::conflict('An acceptance is already being processed.', 'OFFER_CLAIM_IN_PROGRESS');
            }
        }
        try {
            return $this->commitOfferResponse($consultation, $offer, $decision, $note, $profile);
        } finally {
            if (is_string($lease)) {
                $dispatch->release($offer, $lease);
            }
        }
    }

    private function commitOfferResponse(Consultation $consultation, ConsultationOffer $offer, string $decision, ?string $note, LawyerProfile $profile): array
    {
        return DB::transaction(function () use ($consultation, $offer, $decision, $note, $profile): array {
            $lockedOffer = ConsultationOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $lockedConsultation = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            if ($decision === 'accept') {
                if ($lockedOffer->status === 'accepted' && $lockedConsultation->lawyer_profile_id === $profile->id
                    && in_array($lockedConsultation->status, ['accepted', 'active'], true)) {
                    return ['consultation' => $lockedConsultation, 'offer' => $lockedOffer];
                }
                if ($lockedOffer->status !== 'accepted' && $lockedConsultation->offers()->where('status', 'accepted')->exists()) {
                    throw ApiException::conflict('This consultation was taken.', 'OFFER_TAKEN');
                }
            }

            if ($lockedConsultation->requiresAdminAssignment() || $lockedOffer->status !== 'offered' || $lockedConsultation->status !== 'offer_sent') {
                throw ApiException::conflict('This offer is no longer valid.', 'OFFER_NO_LONGER_VALID');
            }

            if ($lockedOffer->expires_at?->isPast()) {
                throw ApiException::conflict('This offer has expired.', 'OFFER_EXPIRED');
            }

            /** @var LawyerProfile $freshProfile */
            $freshProfile = LawyerProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $presence = $freshProfile->presence;

            $scheduled = $lockedConsultation->mode === 'appointment';
            if ($scheduled && $decision === 'wait') {
                throw ApiException::conflict('Accept or decline this scheduled booking.');
            }
            if ($decision === 'accept') {
                if ($freshProfile->verification_status !== 'approved' || ! $freshProfile->is_active || (! $scheduled && ! $freshProfile->accepts_instant)) {
                    throw ApiException::conflict('You are no longer eligible for instant assignments.', 'LAWYER_NOT_ELIGIBLE');
                }

                if (! $scheduled && ($presence === null || $presence->status !== 'online' || ! AvailabilityService::isFresh($presence))) {
                    throw ApiException::conflict('You must be online to accept a consultation.', 'LAWYER_OFFLINE');
                }

                if (! $scheduled && $presence->current_load >= $presence->max_concurrent) {
                    throw ApiException::conflict(
                        'You already have the maximum number of active consultations.',
                        'PRESENCE_LOAD_FULL',
                    );
                }

                if (! $scheduled && ! $this->availabilityService->canReceiveInstant($freshProfile, $lockedConsultation->consultationType->code, (int) $lockedConsultation->expected_duration_minutes)) {
                    throw ApiException::conflict('This request is outside your availability.', 'LAWYER_UNAVAILABLE');
                }
                if ($scheduled) {
                    $this->assertAppointmentSlotIsFree($freshProfile->id, $lockedConsultation->scheduled_at->toIso8601String(), (int) $lockedConsultation->expected_duration_minutes, $lockedConsultation->id);
                }

                if ($lockedConsultation->lawyer_profile_id !== null
                    && $lockedConsultation->lawyer_profile_id !== $freshProfile->id) {
                    throw ApiException::conflict('This consultation is already assigned.', 'ALREADY_ASSIGNED');
                }
            }

            $offerStatus = match ($decision) {
                'accept' => 'accepted',
                'reject' => 'rejected',
                default => 'wait_requested',
            };

            $updatedOffers = ConsultationOffer::query()
                ->whereKey($lockedOffer->id)
                ->where('status', 'offered')
                ->update([
                    'status' => $offerStatus,
                    'responded_at' => now(),
                    'response_note' => $note,
                ]);

            if ($updatedOffers === 0) {
                throw ApiException::conflict('This offer was already answered.', 'OFFER_NO_LONGER_VALID');
            }

            if ($decision === 'accept') {
                $from = $lockedConsultation->status;
                $assigned = Consultation::query()
                    ->whereKey($lockedConsultation->id)
                    ->where('status', 'offer_sent')
                    ->update([
                        'lawyer_profile_id' => $freshProfile->id,
                        'accepted_at' => now(),
                    ]);

                if ($assigned === 0) {
                    throw ApiException::conflict('This consultation was assigned concurrently.', 'ALREADY_ASSIGNED');
                }

                $lockedConsultation->lawyer_profile_id = $freshProfile->id;
                $this->transition($lockedConsultation, 'accepted', 'lawyer', $freshProfile->user_id, 'offer_sent');
                if (! $scheduled && in_array($lockedConsultation->consultationType?->code, ['voice', 'video'], true)) {
                    $automatic = $this->canReplaceUnstartedCall($lockedConsultation);
                    $seconds = $automatic ? max(30, (int) config('consultation.instant_call_start_timeout_seconds', 90)) : 1800;
                    $lockedConsultation->update(['metadata' => array_merge($lockedConsultation->metadata ?? [], [
                        'callback_pending' => true,
                        'callback_due_at' => now()->addSeconds($seconds)->toIso8601String(),
                    ])]);
                    $this->notificationService->notify(
                        $freshProfile->user,
                        'consultation.callback_due',
                        $automatic ? 'Call the client now' : 'Call the client within 30 minutes',
                        'Open the accepted consultation and call the client before the callback deadline.',
                        ['consultation_id' => $lockedConsultation->public_id],
                    );
                }
                $description = data_get($lockedConsultation->metadata, 'notes');
                if (is_string($description) && trim($description) !== ''
                    && ! ConsultationMessage::query()->where('consultation_id', $lockedConsultation->id)
                        ->where('sender_user_id', $lockedConsultation->customer_id)->where('body', $description)->exists()) {
                    $this->createMessage($lockedConsultation->customer, $lockedConsultation, ['body' => $description], null);
                }
                foreach (Attachment::query()->where('attachable_type', Consultation::class)
                    ->where('attachable_id', $lockedConsultation->id)->where('purpose', 'document_support')
                    ->where('uploaded_by', $lockedConsultation->customer_id)->pluck('id') as $id) {
                    if (! ConsultationMessage::query()->where('consultation_id', $lockedConsultation->id)->where('attachment_id', $id)->exists()) {
                        $this->createMessage($lockedConsultation->customer, $lockedConsultation, [], (int) $id);
                    }
                }
                if (! $scheduled) {
                    $this->incrementLoad($freshProfile->id);
                }
                $this->addBusySlot($lockedConsultation);
                if (FastDispatch::enabled()) {
                    $payload = [
                        'consultation_public_id' => $lockedConsultation->public_id,
                        'offer_id' => $lockedOffer->id,
                        'status' => 'accepted',
                    ];
                    event(new ConsultationAccepted($lockedConsultation->customer_id, $freshProfile->id, $payload));
                    foreach ($lockedConsultation->offers()->where('id', '!=', $lockedOffer->id)->get(['id', 'lawyer_profile_id']) as $previousOffer) {
                        event(new OfferTaken($previousOffer->lawyer_profile_id, [
                            ...$payload, 'offer_id' => $previousOffer->id,
                        ]));
                    }
                }
                DB::afterCommit(static fn () => app(FastDispatch::class)->close($lockedOffer));
                $this->recordEvent($lockedConsultation, 'lawyer', $freshProfile->user_id, 'offer_accepted', $from, 'accepted');
                $this->publishStatus($lockedConsultation, $from, 'accepted');
                $this->publishAssignmentStatus($lockedConsultation, 'offer_accepted', 'A lawyer has accepted your request.');
                $this->notificationService->notify(
                    $lockedConsultation->customer,
                    'consultation.accepted',
                    'Lawyer accepted your request',
                    'Your consultation has been accepted.',
                    ['consultation_id' => $lockedConsultation->public_id],
                );
            } elseif ($decision === 'reject') {
                DB::afterCommit(static fn () => app(FastDispatch::class)->close($lockedOffer));
                ConsultationExcludedLawyer::query()->updateOrCreate(
                    [
                        'consultation_id' => $lockedConsultation->id,
                        'lawyer_profile_id' => $freshProfile->id,
                    ],
                    ['reason' => 'rejected', 'excluded_until' => null],
                );
                $this->transition($lockedConsultation, 'awaiting_assignment', 'lawyer', $freshProfile->user_id, 'offer_sent');
                $this->recordEvent($lockedConsultation, 'lawyer', $freshProfile->user_id, 'offer_rejected', 'offer_sent', 'awaiting_assignment');
                if ($lockedConsultation->mode === 'instant' && data_get($lockedConsultation->metadata, 'preferred_lawyer_profile_id')) {
                    if (! $this->canChangeAssignment($lockedConsultation)) {
                        $this->markAssignmentFailed($lockedConsultation, 'selected_lawyer_declined');

                        return ['consultation' => $lockedConsultation->fresh(), 'offer' => $lockedOffer->fresh()];
                    }
                    $lockedConsultation->update(['metadata' => [...$lockedConsultation->metadata, 'declined' => true]]);
                    $this->publishStatus($lockedConsultation, 'offer_sent', 'awaiting_assignment');
                    $this->publishAssignmentStatus($lockedConsultation, 'declined', 'Your selected lawyer declined. Choose another lawyer or use automatic assignment.');

                    return ['consultation' => $lockedConsultation->fresh(), 'offer' => $lockedOffer->fresh()];
                }
                $this->publishStatus($lockedConsultation, 'offer_sent', 'awaiting_assignment');
                $this->publishAssignmentStatus($lockedConsultation, 'searching', 'Looking for another lawyer.');
                $this->dispatchAssignment($lockedConsultation, false);
            } else {
                $deadline = now()->addSeconds($this->customerWaitTimeoutSeconds());
                ConsultationWaitRequest::query()->create([
                    'consultation_id' => $lockedConsultation->id,
                    'offer_id' => $lockedOffer->id,
                    'lawyer_profile_id' => $freshProfile->id,
                    'requested_at' => now(),
                    'decision_deadline_at' => $deadline,
                    'notes' => $note,
                ]);
                $this->transition($lockedConsultation, 'waiting_customer_decision', 'lawyer', $freshProfile->user_id, 'offer_sent');
                $this->recordEvent($lockedConsultation, 'lawyer', $freshProfile->user_id, 'wait_requested', 'offer_sent', 'waiting_customer_decision');
                $this->publishStatus($lockedConsultation, 'offer_sent', 'waiting_customer_decision');
                $this->publishAssignmentStatus($lockedConsultation, 'wait_requested', 'A lawyer asked you to wait.', [
                    'offer_id' => $lockedOffer->id,
                    'deadline' => $deadline->toIso8601String(),
                ]);
                $this->notificationService->notify(
                    $lockedConsultation->customer,
                    'consultation.wait_requested',
                    'Wait request',
                    'A lawyer asked you to wait while they finish another consultation.',
                    ['consultation_id' => $lockedConsultation->public_id, 'offer_id' => $lockedOffer->id],
                );
            }

            return ['consultation' => $lockedConsultation->fresh(), 'offer' => $lockedOffer->fresh()];
        });
    }

    public function waitDecision(User $customer, Consultation $consultation, string $decision): Consultation
    {
        if ($consultation->customer_id !== $customer->id) {
            throw ApiException::forbidden();
        }

        if ($consultation->status !== 'waiting_customer_decision') {
            throw ApiException::conflict('No wait decision is pending.', 'WAIT_DECISION_NOT_PENDING');
        }

        $waitRequest = ConsultationWaitRequest::query()
            ->where('consultation_id', $consultation->id)
            ->where('customer_decision', 'pending')
            ->latest('id')
            ->firstOrFail();

        return DB::transaction(function () use ($consultation, $waitRequest, $decision): Consultation {
            /** @var ConsultationWaitRequest $lockedRequest */
            $lockedRequest = ConsultationWaitRequest::query()->whereKey($waitRequest->id)->lockForUpdate()->firstOrFail();
            /** @var Consultation $lockedConsultation */
            $lockedConsultation = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if ($lockedConsultation->status !== 'waiting_customer_decision' || $lockedRequest->customer_decision !== 'pending') {
                throw ApiException::conflict('No wait decision is pending.', 'WAIT_DECISION_NOT_PENDING');
            }

            $updated = ConsultationWaitRequest::query()
                ->whereKey($lockedRequest->id)
                ->where('customer_decision', 'pending')
                ->update([
                    'customer_decision' => $decision,
                    'decided_at' => now(),
                ]);

            if ($updated === 0) {
                throw ApiException::conflict('No wait decision is pending.', 'WAIT_DECISION_NOT_PENDING');
            }

            ConsultationExcludedLawyer::query()->updateOrCreate(
                [
                    'consultation_id' => $lockedConsultation->id,
                    'lawyer_profile_id' => $lockedRequest->lawyer_profile_id,
                ],
                [
                    'reason' => 'wait_skipped',
                    'excluded_until' => $decision === 'wait'
                        ? now()->addSeconds((int) config('consultation.wait_hold_seconds', 120))
                        : null,
                ],
            );

            $this->transition($lockedConsultation, 'awaiting_assignment', 'customer', $lockedConsultation->customer_id, 'waiting_customer_decision');
            $this->recordEvent($lockedConsultation, 'customer', $lockedConsultation->customer_id, 'wait_decision', 'waiting_customer_decision', 'awaiting_assignment', ['decision' => $decision]);
            $this->publishStatus($lockedConsultation, 'waiting_customer_decision', 'awaiting_assignment');
            $this->publishAssignmentStatus($lockedConsultation, 'wait_decision', 'Continuing the search.', ['decision' => $decision]);
            $this->dispatchAssignment($lockedConsultation);

            return $lockedConsultation->fresh();
        });
    }

    public function start(Consultation $consultation, User $actor): Consultation
    {
        if (! in_array($consultation->status, ['accepted', 'active'], true)) {
            throw ApiException::conflict('Only an accepted consultation can be started.', 'CONSULTATION_NOT_ACCEPTED');
        }

        if (! $this->isParticipant($consultation, $actor)) {
            throw ApiException::forbidden();
        }

        $from = $consultation->status;
        $consultation->update(['started_at' => $consultation->started_at ?? now()]);
        $this->transition($consultation, 'active', 'system', $actor->id, $from);
        $this->recordEvent($consultation, 'system', $actor->id, 'started', $from, 'active');
        $this->publishStatus($consultation, $from, 'active');

        return $consultation->fresh();
    }

    public function end(Consultation $consultation, User $actor, bool $adminClose = false): Consultation
    {
        $adminClose = $adminClose && $actor->hasRole('admin');
        if (! $adminClose && ! $this->isParticipant($consultation, $actor)) {
            throw ApiException::forbidden();
        }

        return DB::transaction(function () use ($consultation, $actor, $adminClose): Consultation {
            $consultation = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            $documentDiscussion = $this->isDocumentSupport($consultation);
            $lawyerClose = ($documentDiscussion || data_get($consultation->metadata, 'free_chat') === true)
                && $consultation->lawyerProfile?->user_id === $actor->id;
            if (($consultation->status !== 'active' && ! ($lawyerClose && $consultation->status === 'accepted'))
                || (! $adminClose && ! $this->isParticipant($consultation, $actor))) {
                throw ApiException::conflict('This consultation is no longer active.', 'CONSULTATION_NOT_ACTIVE');
            }
            if (! $adminClose && ! $lawyerClose && $consultation->requiresAdminAssignment()) {
                throw ApiException::conflict('The assigned lawyer or an administrator closes this order.', 'DOCUMENT_DISCUSSION_OPEN');
            }
            if (! $adminClose && ! $lawyerClose && $documentDiscussion && $consultation->accepted_at?->gt(now()->subDay())) {
                throw ApiException::conflict('Document discussions stay open for 24 hours.', 'DOCUMENT_DISCUSSION_OPEN');
            }
            if (($adminClose || $lawyerClose) && $this->currentCallSession($consultation) !== null) {
                $this->endCall($consultation);
            }
            if ($consultation->status === 'accepted') {
                $consultation->update(['started_at' => $consultation->accepted_at ?? now()]);
                $this->transition($consultation, 'active', 'lawyer', $actor->id, 'accepted');
            }
            $seconds = (int) max(0, now()->getTimestamp() - ($consultation->started_at ?? now())->getTimestamp());
            $minutes = max(1, (int) ceil($seconds / 60));
            $type = $consultation->consultationType;
            $included = max(1, (int) ($consultation->price_snapshot['duration_minutes'] ?? $type->initial_minutes));

            $consultation->update([
                'ended_at' => now(),
                'actual_duration_minutes' => $minutes,
                'billed_minutes' => $included,
            ]);
            $this->transition($consultation, 'completed', $adminClose ? 'admin' : 'system', $actor->id, 'active');

            if ($consultation->lawyer_profile_id !== null) {
                if ($consultation->mode === 'instant' && ! $consultation->requiresAdminAssignment()) {
                    $this->decrementLoad($consultation->lawyer_profile_id);
                }
                LawyerProfile::query()->where('id', $consultation->lawyer_profile_id)->increment('total_consultations');
                $this->ledgerService->creditLawyer($consultation, (int) $consultation->lawyer_payout_minor);
            }

            $this->recordEvent($consultation, 'system', $actor->id, 'ended', 'active', 'completed', [
                'duration_seconds' => $seconds,
                'billed_minutes' => $consultation->billed_minutes,
            ]);
            $this->publishStatus($consultation, 'active', 'completed');

            return $consultation->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function cancel(User $actor, Consultation $consultation, array $data): Consultation
    {
        if (! $this->isParticipant($consultation, $actor) && ! $actor->hasRole('admin')) {
            throw ApiException::forbidden();
        }

        if (in_array($consultation->status, self::TERMINAL_CONSULTATION_STATUSES, true)) {
            throw ApiException::conflict('This consultation can no longer be cancelled.', 'CONSULTATION_NOT_CANCELLABLE');
        }

        return DB::transaction(function () use ($actor, $consultation, $data): Consultation {
            /** @var Consultation $locked */
            $locked = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (in_array($from, self::TERMINAL_CONSULTATION_STATUSES, true)) {
                throw ApiException::conflict('This consultation can no longer be cancelled.', 'CONSULTATION_NOT_CANCELLABLE');
            }
            if ($data['reason_code'] === 'customer_cancelled_matching' && ! in_array($from, self::ACTIVE_ASSIGNMENT_STATUSES, true)) {
                throw ApiException::conflict('The booking status has changed. Review the booking before cancelling.', 'CONSULTATION_STALE');
            }

            $payment = $locked->payments()->where('status', 'captured')->latest('id')->first();
            $terms = $this->refundTerms($locked, $payment === null ? 0 : (int) $payment->total_minor);
            $started = in_array($locked->consultationType?->code, ['voice', 'video'], true)
                ? $locked->callSessions()->whereNotNull('connected_at')->exists()
                : $locked->started_at !== null;
            $refundMinor = ! $started && $payment !== null ? $terms['refund_minor'] : 0;

            ConsultationCancellation::query()->create([
                'consultation_id' => $locked->id,
                'actor_type' => $actor->hasRole('admin') ? 'admin' : ($locked->customer_id === $actor->id ? 'customer' : 'lawyer'),
                'actor_id' => $actor->id,
                'reason_code' => $data['reason_code'],
                'reason_text' => $data['reason_text'] ?? null,
                'fee_minor' => ! $started ? $terms['fee_minor'] : 0,
                'refund_minor' => $refundMinor,
                'currency' => $locked->currency,
            ]);

            $locked->update([
                'cancellation_reason' => $data['reason_code'],
                'cancelled_by' => $actor->id,
            ]);
            $this->transition($locked, 'cancelled', 'system', $actor->id, $from);

            if ($locked->mode === 'instant' && $locked->lawyer_profile_id !== null && ! $locked->requiresAdminAssignment()) {
                $this->decrementLoad($locked->lawyer_profile_id);
            }

            if ($refundMinor > 0) {
                $this->refundCapturedPayment($locked, $refundMinor, (string) $data['reason_code'], $actor);
            }

            $finalStatus = (string) $locked->fresh()->status;
            $this->recordEvent($locked, 'system', $actor->id, 'cancelled', $from, $finalStatus, [
                'reason_code' => $data['reason_code'],
                'refund_minor' => $refundMinor,
                'fee_minor' => $terms['fee_minor'],
            ]);
            $this->publishStatus($locked, $from, $finalStatus);
            foreach ([$locked->customer, $locked->lawyerProfile?->user] as $recipient) {
                if ($recipient && $recipient->id !== $actor->id) {
                    $this->notificationService->notify($recipient, 'consultation.cancelled', 'Consultation cancelled',
                        'Open Consult to review the booking.', ['consultation_id' => $locked->public_id]);
                }
            }

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createConsultation(User $customer, ConsultationType $type, ExpertiseSubcategory $subcategory, PriceQuote $quote, array $attributes): Consultation
    {
        $snapshot = is_array($quote->price_snapshot) ? $quote->price_snapshot : [];
        $commissionMinor = (int) data_get($snapshot, 'commission_minor', 0);
        $assignmentTtl = $this->assignmentTtl();
        $scheduledAt = $attributes['scheduled_at'] ?? null;
        $expiresAt = $attributes['mode'] === 'appointment' && $scheduledAt !== null
            ? CarbonImmutable::parse($scheduledAt)->addMinutes($quote->duration_minutes)
            : CarbonImmutable::now()->addSeconds($assignmentTtl);

        return Consultation::query()->create(array_merge([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => $attributes['mode'],
            'status' => $attributes['status'],
            'priority' => $this->assignmentPriority(),
            'expires_at' => $expiresAt,
            'expected_duration_minutes' => $quote->duration_minutes,
            'billed_minutes' => $quote->duration_minutes,
            'price_snapshot' => [
                'quote_public_id' => $quote->public_id,
                'base_minor' => $quote->base_minor,
                'duration_minutes' => $quote->duration_minutes,
                'rules' => $snapshot,
            ],
            'tax_snapshot' => data_get($snapshot, 'tax_rule', []),
            'commission_snapshot' => data_get($snapshot, 'commission_rule', []),
            'total_minor' => $quote->total_minor,
            'tax_minor' => $quote->tax_minor,
            'platform_commission_minor' => $commissionMinor,
            'lawyer_payout_minor' => max(0, $quote->base_minor - $commissionMinor),
            'currency' => $quote->currency,
            'metadata' => [],
        ], array_intersect_key($attributes, array_flip(['lawyer_profile_id', 'scheduled_at', 'metadata']))));
    }

    public function recordEvent(
        Consultation $consultation,
        string $actorType,
        ?int $actorId,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        array $payload = [],
    ): ConsultationEvent {
        return ConsultationEvent::query()->create([
            'consultation_id' => $consultation->id,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
        ]);
    }

    private function assignmentTtl(): int
    {
        return max(
            (int) config('consultation.assignment_timeout_seconds', 180),
            $this->lawyerResponseTimeoutSeconds() + $this->customerWaitTimeoutSeconds(),
        );
    }

    public function transition(
        Consultation $consultation,
        string $status,
        string $actorType,
        ?int $actorId,
        ?string $expectedStatus = null,
    ): bool {
        if ($expectedStatus !== null && $consultation->status !== $expectedStatus) {
            throw ApiException::conflict('The consultation status changed concurrently.', 'CONSULTATION_STALE');
        }

        $from = $consultation->status;
        $updated = Consultation::query()
            ->whereKey($consultation->id)
            ->when($expectedStatus !== null, fn (Builder $query): Builder => $query->where('status', $expectedStatus))
            ->update(['status' => $status]);

        if ($updated === 0) {
            throw ApiException::conflict('The consultation status changed concurrently.', 'CONSULTATION_STALE');
        }

        $consultation->status = $status;
        if (in_array($status, ['assignment_failed', 'cancelled', 'expired'], true)) {
            foreach ($consultation->payments()->whereNotNull('coupon_id')->get() as $payment) {
                app(CouponService::class)->releaseForPayment($payment);
            }
        }
        if (in_array($status, self::TERMINAL_CONSULTATION_STATUSES, true)) {
            LawyerBusySlot::query()->where('consultation_id', $consultation->id)->delete();
        }
        $this->recordEvent($consultation, $actorType, $actorId, 'status_changed', $from, $status);

        return true;
    }

    public function expireDueOffers(): int
    {
        $offers = ConsultationOffer::query()
            ->whereIn('status', ['offered', 'wait_requested'])
            ->where(fn (Builder $q) => $q->where('expires_at', '<=', now())
                ->orWhere(fn (Builder $live) => $live->where('status', 'offered')
                    ->whereHas('consultation', fn (Builder $c) => $c->where('mode', 'instant')
                        ->where('status', 'offer_sent')->whereNull('metadata->preferred_lawyer_profile_id'))))
            ->with(['lawyerProfile.presence', 'consultation.consultationType'])
            ->orderBy('id')
            ->get();

        $expired = 0;
        foreach ($offers as $offer) {
            $timeout = $offer->expires_at->isPast();
            if (! $timeout && $offer->lawyerProfile && $this->availabilityService->canReceiveInstant(
                $offer->lawyerProfile, $offer->consultation->consultationType->code, (int) $offer->consultation->expected_duration_minutes
            )) {
                continue;
            }
            if ($this->expireOffer($offer, $timeout ? 'timeout' : 'unavailable')) {
                $expired++;
            }
        }

        return $expired;
    }

    public function expireDueWaitRequests(): int
    {
        $waitRequests = ConsultationWaitRequest::query()
            ->where('customer_decision', 'pending')
            ->where('decision_deadline_at', '<=', now())
            ->orderBy('id')
            ->get();

        $expired = 0;
        foreach ($waitRequests as $waitRequest) {
            if ($this->expireWaitRequest($waitRequest)) {
                $expired++;
            }
        }

        return $expired;
    }

    public function updateServiceOrder(User $lawyer, Consultation $consultation, array $data): Consultation
    {
        return DB::transaction(function () use ($lawyer, $consultation, $data): Consultation {
            $order = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if ($order->lawyerProfile?->user_id !== $lawyer->id || ! $this->isDocumentSupport($order)) {
                throw ApiException::forbidden();
            }
            if (! in_array($order->status, ['accepted', 'active'], true)) {
                throw ApiException::conflict('This order is closed.', 'ORDER_CLOSED');
            }

            $deliver = $data['action'] === 'deliver';
            if (! $deliver && ! $order->clientCanUpload()) {
                throw ApiException::validation('Client document uploads are disabled for this service.');
            }
            $message = trim($data['message']);
            if ($message === '') {
                throw ApiException::validation('Enter a message for the client.');
            }
            if (isset($data['attachment_id']) && ! Attachment::query()->whereKey($data['attachment_id'])->where('purpose', 'service_deliverable')->exists()) {
                throw ApiException::validation('Attach a review deliverable for this order.');
            }
            $this->sendMessage($lawyer, $order, ['body' => $message, 'attachment_id' => $data['attachment_id'] ?? null]);
            $order->update(['metadata' => [
                ...($order->metadata ?? []),
                'requested_documents' => $deliver ? null : $message,
                ...($deliver ? ['written_summary' => $message, 'delivered_at' => now()->toIso8601String()] : []),
            ]]);
            if ($deliver) {
                $order = $this->end($order, $lawyer);
            }
            $title = $deliver ? 'Your review is ready' : 'Your lawyer requested documents';
            $event = $deliver ? 'consultation.review_delivered' : 'consultation.documents_requested';
            $this->notificationService->notify($order->customer, $event, $title, 'Open your order for details.', [
                'consultation' => $order->public_id,
            ]);

            return $order;
        });
    }

    private function isDocumentSupport(Consultation $consultation): bool
    {
        return data_get($consultation->price_snapshot, 'rules.document_review') !== null
            || data_get($consultation->metadata, 'custom_service_id') !== null
            || str_starts_with((string) data_get($consultation->metadata, 'notes'), 'Legal Document Support · ')
            || str_starts_with((string) data_get($consultation->metadata, 'notes'), 'Document review for ');
    }

    private function completeDiscussion(Consultation $consultation): void
    {
        if ($consultation->status === 'accepted') {
            $consultation->update(['started_at' => $consultation->accepted_at ?? now()]);
            $this->transition($consultation, 'active', 'system', null, 'accepted');
        }
        if ($this->currentCallSession($consultation) !== null) {
            $this->endCall($consultation);
        }
        $this->end($consultation, $consultation->customer);
    }

    public function completeExpiredConsultations(): void
    {
        Consultation::query()->whereIn('status', ['accepted', 'active'])
            ->where(fn (Builder $query): Builder => $query
                ->where('accepted_at', '<=', now()->subDay())
                ->orWhereHas('callSessions', fn (Builder $calls): Builder => $calls
                    ->where('status', 'connected')->whereNotNull('connected_at')))
            ->eachById(function (Consultation $consultation): void {
                DB::transaction(function () use ($consultation): void {
                    $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
                    if (! in_array($locked->status, ['accepted', 'active'], true)) {
                        return;
                    }
                    if (! $locked->requiresAdminAssignment() && $this->isDocumentSupport($locked) && $locked->accepted_at?->lte(now()->subDay())) {
                        $this->completeDiscussion($locked);

                        return;
                    }
                    $call = $this->currentCallSession($locked);
                    $minutes = max(1, (int) $locked->expected_duration_minutes);
                    if ($call?->connected_at?->lte(now()->subMinutes($minutes))) {
                        if ($this->isDocumentSupport($locked)) {
                            $this->endCall($locked);
                        } else {
                            $this->completeDiscussion($locked);
                        }
                    }
                });
            });
    }

    public function reassignMissedCallbacks(): void
    {
        Consultation::query()->whereIn('status', ['accepted', 'active'])
            ->where('accepted_at', '<=', now()->subSeconds(30))
            ->whereJsonContains('metadata->callback_pending', true)
            ->eachById(function (Consultation $consultation): void {
                if ($this->callbackDeadline($consultation)?->isFuture() !== false) {
                    return;
                }
                DB::transaction(function () use ($consultation): void {
                    $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
                    if (! in_array($locked->status, ['accepted', 'active'], true)
                        || $this->callbackDeadline($locked)?->isFuture() !== false
                        || ! data_get($locked->metadata, 'callback_pending')
                        || $locked->lawyer_profile_id === null) {
                        return;
                    }

                    if (! $this->canReplaceUnstartedCall($locked)
                        || $locked->callSessions()->whereNotNull('connected_at')->exists()) {
                        $locked->update(['metadata' => [
                            ...$locked->metadata,
                            'callback_pending' => false,
                            'missed_at' => now()->toIso8601String(),
                        ]]);
                        $this->notificationService->notify(
                            $locked->customer, 'call.missed', 'Your consultation has not started',
                            'Open Consult to request a callback or review your booking.',
                            ['consultation' => $locked->public_id],
                        );

                        return;
                    }

                    $this->decrementLoad($locked->lawyer_profile_id);
                    LawyerBusySlot::query()->where('consultation_id', $locked->id)->delete();
                    $locked->callSessions()->whereIn('status', ['ringing', 'connected'])->update(['status' => 'ended']);
                    $from = $locked->status;
                    $locked->update([
                        'metadata' => array_merge($locked->metadata, [
                            'callback_pending' => false,
                            'callback_due_at' => null,
                            'callback_previous_lawyer' => $locked->lawyer_profile_id,
                        ]),
                        'lawyer_profile_id' => null,
                        'accepted_at' => null,
                        'started_at' => null,
                        'expires_at' => now()->addSeconds((int) config('consultation.assignment_timeout_seconds', 180)),
                    ]);
                    $this->transition($locked, 'awaiting_assignment', 'system', null, $from);
                    $this->publishStatus($locked, $from, 'awaiting_assignment');
                    $this->publishAssignmentStatus($locked, 'awaiting_assignment', 'Your advocate missed the callback. We are finding a replacement.');
                    $this->notificationService->notify($locked->customer, 'consultation.reassigned', 'Finding another advocate',
                        'Open Consult to follow your booking.', ['consultation_id' => $locked->public_id]);
                    $this->dispatchAssignment($locked, false);
                });
            });
    }

    public function retryWaitingAssignments(): void
    {
        Consultation::query()->where('status', 'awaiting_assignment')
            ->where(fn (Builder $q) => $q->whereNull('metadata->declined')->orWhereJsonDoesntContain('metadata->declined', true))
            ->whereNotIn('id', Consultation::query()->manualOrders()->select('id'))
            ->where(fn (Builder $query) => $query->whereNull('metadata->business_callback_pending')->orWhereJsonDoesntContain('metadata->business_callback_pending', true))
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->eachById(fn (Consultation $consultation) => $this->dispatchAssignment($consultation, false));
    }

    public function sendAppointmentReminders(): void
    {
        Consultation::query()->where('mode', 'appointment')->where('status', 'accepted')
            ->whereBetween('scheduled_at', [now(), now()->addMinutes(30)])
            ->eachById(function (Consultation $booking): void {
                DB::transaction(function () use ($booking): void {
                    $row = Consultation::query()->lockForUpdate()->findOrFail($booking->id);
                    if ($row->status !== 'accepted' || ! $row->scheduled_at?->isFuture()
                        || $row->scheduled_at->gt(now()->addMinutes(30))) {
                        return;
                    }
                    $time = $row->scheduled_at->toIso8601String();
                    if (data_get($row->metadata, 'reminder_for') === $time) {
                        return;
                    }
                    $row->update(['metadata' => [...($row->metadata ?? []), 'reminder_for' => $time]]);
                    foreach ([$row->customer, $row->lawyerProfile?->user] as $recipient) {
                        if ($recipient) {
                            $this->notificationService->notify($recipient, 'consultation.reminder', 'Upcoming consultation',
                                'Your appointment starts within 30 minutes.', ['consultation_id' => $row->public_id]);
                        }
                    }
                });
            });
    }

    public function expireStaleAssignments(): int
    {
        $stale = Consultation::query()
            ->whereIn('status', self::ACTIVE_ASSIGNMENT_STATUSES)
            ->whereNull('metadata->keep_waiting')
            ->whereNotIn('id', Consultation::query()->manualOrders()->select('id'))
            ->where(fn (Builder $query) => $query->whereNull('metadata->business_callback_pending')->orWhereJsonDoesntContain('metadata->business_callback_pending', true))
            ->where(function (Builder $query): void {
                $query->where('expires_at', '<=', now())
                    ->orWhere(fn (Builder $instant) => $instant->where('mode', 'instant')
                        ->where('updated_at', '<=', now()->subSeconds(
                            (int) config('consultation.assignment_timeout_seconds', 180),
                        )));
            })
            ->orderBy('id')
            ->get();

        $expired = 0;
        foreach ($stale as $consultation) {
            $expired += DB::transaction(function () use ($consultation): int {
                /** @var Consultation $locked */
                $locked = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, self::ACTIVE_ASSIGNMENT_STATUSES, true)) {
                    return 0;
                }

                $reason = $locked->expires_at?->isPast() === true ? 'consultation_expired' : 'assignment_timeout';
                $this->markAssignmentFailed($locked, $reason);

                return 1;
            });
        }

        return $expired;
    }

    public function markAssignmentFailed(Consultation $consultation, string $reason): void
    {
        DB::transaction(function () use ($consultation, $reason): void {
            /** @var Consultation $locked */
            $locked = Consultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, self::ACTIVE_ASSIGNMENT_STATUSES, true)) {
                return;
            }

            if ($reason === 'assignment_job_failed' && data_get($locked->metadata, 'keep_waiting')) {
                return;
            }

            $from = $locked->status;
            $this->transition($locked, 'assignment_failed', 'system', null, $from);
            $this->recordEvent($locked, 'system', null, 'assignment_failed', $from, 'assignment_failed', [
                'reason' => $reason,
            ]);
            $this->publishStatus($locked, $from, 'assignment_failed');
            $this->publishAssignmentStatus($locked, 'assignment_failed', 'We could not assign a lawyer to your request.', [
                'reason' => $reason,
            ]);
            $this->notificationService->notify(
                $locked->customer,
                'consultation.assignment_failed',
                'Assignment could not be completed',
                'We could not find an available lawyer for your request.',
                ['consultation_id' => $locked->public_id, 'reason' => $reason],
            );

            if (! $this->shouldRefundFailedAssignment()) {
                return;
            }

            $payment = $locked->payments()->where('status', 'captured')->latest('id')->first();
            $terms = $this->assignmentFailureRefundTerms($payment === null ? 0 : (int) $payment->total_minor);
            $refund = $this->refundCapturedPayment($locked, $terms['refund_minor'], 'assignment_failed', null);

            ConsultationCancellation::query()->firstOrCreate(
                ['consultation_id' => $locked->id],
                [
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'reason_code' => 'assignment_failed:'.$reason,
                    'reason_text' => $reason,
                    'fee_minor' => $terms['fee_minor'],
                    'refund_minor' => $refund?->amount_minor ?? 0,
                    'currency' => $locked->currency,
                ],
            );
        });
    }

    private function canReplaceUnstartedCall(Consultation $consultation): bool
    {
        return $consultation->mode === 'instant'
            && ! data_get($consultation->metadata, 'preferred_lawyer_profile_id')
            && ! $this->isDocumentSupport($consultation);
    }

    private function callbackDeadline(Consultation $consultation): ?CarbonImmutable
    {
        $deadline = data_get($consultation->metadata, 'callback_due_at');

        return $deadline ? CarbonImmutable::parse($deadline) : $consultation->accepted_at?->toImmutable()->addMinutes(30);
    }

    public function expireOffer(ConsultationOffer $offer, string $reason): bool
    {
        return DB::transaction(function () use ($offer, $reason): bool {
            /** @var ConsultationOffer|null $locked */
            $locked = ConsultationOffer::query()->whereKey($offer->id)->lockForUpdate()->first();

            if ($locked === null
                || ! in_array($locked->status, ['offered', 'wait_requested'], true)
                || ($reason === 'unavailable' ? $locked->status !== 'offered' : $locked->expires_at?->isPast() !== true)) {
                return false;
            }

            $updated = ConsultationOffer::query()
                ->whereKey($locked->id)
                ->whereIn('status', ['offered', 'wait_requested'])
                ->update(['status' => 'expired', 'responded_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            DB::afterCommit(static fn () => app(FastDispatch::class)->close($locked));

            ConsultationExcludedLawyer::query()->updateOrCreate(
                [
                    'consultation_id' => $locked->consultation_id,
                    'lawyer_profile_id' => $locked->lawyer_profile_id,
                ],
                ['reason' => 'timeout', 'excluded_until' => now()->addMinutes(5)],
            );

            /** @var Consultation|null $consultation */
            $consultation = Consultation::query()->whereKey($locked->consultation_id)->lockForUpdate()->first();

            if ($consultation !== null && in_array($consultation->status, ['offer_sent', 'waiting_customer_decision'], true)) {
                $from = $consultation->status;
                ConsultationWaitRequest::query()
                    ->where('offer_id', $locked->id)
                    ->where('customer_decision', 'pending')
                    ->update(['customer_decision' => 'expired', 'decided_at' => now()]);

                $this->transition($consultation, 'awaiting_assignment', 'system', null, $from);
                $this->recordEvent($consultation, 'system', null, 'offer_expired', $from, 'awaiting_assignment', [
                    'offer_id' => $locked->id,
                    'reason' => $reason,
                ]);
                $this->publishStatus($consultation, $from, 'awaiting_assignment');
                $message = data_get($consultation->metadata, 'preferred_lawyer_profile_id')
                    ? 'Waiting for your selected lawyer.'
                    : 'Waiting for the next available lawyer.';
                $this->publishAssignmentStatus($consultation, 'offer_expired', $message, [
                    'offer_id' => $locked->id,
                ]);
                $this->dispatchAssignment($consultation, false);
            }

            return true;
        });
    }

    private function expireWaitRequest(ConsultationWaitRequest $waitRequest): bool
    {
        return DB::transaction(function () use ($waitRequest): bool {
            /** @var ConsultationWaitRequest|null $locked */
            $locked = ConsultationWaitRequest::query()->whereKey($waitRequest->id)->lockForUpdate()->first();

            if ($locked === null
                || $locked->customer_decision !== 'pending'
                || $locked->decision_deadline_at?->isPast() !== true) {
                return false;
            }

            $updated = ConsultationWaitRequest::query()
                ->whereKey($locked->id)
                ->where('customer_decision', 'pending')
                ->update(['customer_decision' => 'expired', 'decided_at' => now()]);

            if ($updated === 0) {
                return false;
            }

            ConsultationExcludedLawyer::query()->updateOrCreate(
                [
                    'consultation_id' => $locked->consultation_id,
                    'lawyer_profile_id' => $locked->lawyer_profile_id,
                ],
                ['reason' => 'wait_skipped', 'excluded_until' => null],
            );

            /** @var Consultation|null $consultation */
            $consultation = Consultation::query()->whereKey($locked->consultation_id)->lockForUpdate()->first();

            if ($consultation !== null && $consultation->status === 'waiting_customer_decision') {
                $this->transition($consultation, 'awaiting_assignment', 'system', null, 'waiting_customer_decision');
                $this->recordEvent($consultation, 'system', null, 'wait_decision', 'waiting_customer_decision', 'awaiting_assignment', [
                    'decision' => 'expired',
                    'wait_request_id' => $locked->id,
                ]);
                $this->publishStatus($consultation, 'waiting_customer_decision', 'awaiting_assignment');
                $this->publishAssignmentStatus($consultation, 'wait_decision_expired', 'The wait request expired. Continuing the search.');
                $this->dispatchAssignment($consultation);
            }

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function publishAssignmentStatus(Consultation $consultation, string $status, string $message, array $extra = []): void
    {
        event(new AssignmentStatusUpdated($consultation->customer_id, array_merge([
            'consultation_public_id' => $consultation->public_id,
            'status' => $status,
            'message' => $message,
        ], $extra)));
    }

    /**
     * @param  array<int, Channel>  $extraChannels
     */
    public function publishStatus(Consultation $consultation, string $from, string $to, array $extraChannels = []): void
    {
        $channels = array_merge([
            new PrivateChannel('consultation.'.$consultation->id),
            new PrivateChannel('customer.'.$consultation->customer_id),
        ], $extraChannels);

        event(new ConsultationStatusChanged($channels, [
            'consultation_public_id' => $consultation->public_id,
            'from' => $from,
            'to' => $to,
        ]));
    }

    public function isParticipant(Consultation $consultation, User $user): bool
    {
        return $consultation->customer_id === $user->id
            || $consultation->lawyerProfile?->user_id === $user->id;
    }

    /**
     * @return LengthAwarePaginator<Consultation>
     */
    public function listForUser(User $user, ?string $view = null, ?string $orderStage = null, bool $customerOnly = false)
    {
        return Consultation::query()
            ->with(['customer', 'consultationType', 'subcategory', 'lawyerProfile.user'])
            ->when($customerOnly, fn (Builder $query) => $query->where('customer_id', $user->id))
            ->when(! $customerOnly && ! $user->hasAnyRole(['admin', 'staff', 'finance']), function (Builder $query) use ($user): void {
                $query->where(fn (Builder $participants) => $participants->where('customer_id', $user->id)
                    ->orWhereHas('lawyerProfile', fn (Builder $q) => $q->where('user_id', $user->id)));
            })
            ->when($view === 'history', fn (Builder $query) => $query->whereIn('status', self::TERMINAL_CONSULTATION_STATUSES))
            ->when($view === 'ongoing', fn (Builder $query) => $query->whereIn('status', ['accepted', 'active']))
            ->when($view === 'pending', fn (Builder $query) => $query->whereIn('status', ['pending_payment', ...self::ACTIVE_ASSIGNMENT_STATUSES]))
            ->when($view === 'orders', fn (Builder $query) => $query->where(fn (Builder $orders) => $orders
                ->whereNotNull('metadata->custom_service_id')
                ->orWhereNotNull('price_snapshot->rules->document_review')
                ->orWhere('metadata->notes', 'like', 'Legal Document Support · %')
                ->orWhere('metadata->notes', 'like', 'Document review for %')))
            ->when($view === 'orders' && $orderStage !== null, fn (Builder $query) => match ($orderStage) {
                'in_review' => $query->whereIn('status', ['accepted', 'active'])->whereNull('metadata->requested_documents'),
                'waiting' => $query->whereIn('status', ['accepted', 'active'])->whereNotNull('metadata->requested_documents'),
                'delivered' => $query->whereNotNull('metadata->delivered_at'),
                'closed' => $query->whereIn('status', self::TERMINAL_CONSULTATION_STATUSES),
                default => $query,
            })
            ->latest('id')
            ->paginate((int) config('api.pagination.default_per_page', 20));
    }

    public function addBusySlot(Consultation $consultation): void
    {
        if ($consultation->lawyer_profile_id === null) {
            return;
        }

        $start = $consultation->scheduled_at ?? now();
        $end = $start->copy()->addMinutes((int) $consultation->expected_duration_minutes);

        $startLiteral = $start->toIso8601String();
        $endLiteral = $end->toIso8601String();

        DB::table('lawyer_busy_slots')->insert([
            'lawyer_profile_id' => $consultation->lawyer_profile_id,
            'consultation_id' => $consultation->id,
            'reason' => 'consultation',
            'during' => DB::raw("tstzrange('".$startLiteral."', '".$endLiteral."', '[)')"),
            'created_at' => now(),
        ]);
    }

    private function incrementLoad(int $lawyerProfileId): void
    {
        LawyerPresence::query()->where('lawyer_profile_id', $lawyerProfileId)
            ->increment('current_load');
    }

    private function decrementLoad(int $lawyerProfileId): void
    {
        LawyerPresence::query()->where('lawyer_profile_id', $lawyerProfileId)
            ->where('current_load', '>', 0)
            ->decrement('current_load');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sendMessage(User $actor, Consultation $consultation, array $data): ConsultationMessage
    {
        if (! $this->isParticipant($consultation, $actor) && ! $actor->hasRole('admin')) {
            throw ApiException::forbidden();
        }

        $attachmentId = isset($data['attachment_id']) ? (int) $data['attachment_id'] : null;
        if ($attachmentId !== null) {
            if ($actor->id === $consultation->customer_id && ! $consultation->clientCanUpload()) {
                throw ApiException::validation('Client document uploads are disabled for this service.');
            }
            $attachment = Attachment::query()->findOrFail($attachmentId);
            if ($attachment->uploaded_by !== $actor->id && ! $actor->hasRole('admin')) {
                throw ApiException::forbidden('You may only attach your own files.');
            }

            if ($attachment->attachable_type !== Consultation::class
                || (int) $attachment->attachable_id !== $consultation->id) {
                throw ApiException::forbidden('This attachment does not belong to this consultation.');
            }
        }

        $clientTempId = $data['client_temp_id'] ?? null;
        if ($clientTempId === null) {
            return $this->createMessage($actor, $consultation, $data, $attachmentId);
        }

        if (! is_string($clientTempId) || $clientTempId === '') {
            throw ApiException::validation('The client temp id is invalid.', [
                'client_temp_id' => ['The client temp id must be a non-empty string.'],
            ]);
        }

        $dedupeKey = 'consultation-message:'.$consultation->id.':'.$actor->id.':'.hash('sha256', $clientTempId);
        $messageIdKey = $dedupeKey.':id';

        return Cache::lock($dedupeKey, 10)->block(5, function () use ($actor, $consultation, $data, $attachmentId, $messageIdKey): ConsultationMessage {
            $existingMessageId = Cache::get($messageIdKey);
            if (is_numeric($existingMessageId)) {
                $existingMessage = ConsultationMessage::query()->find((int) $existingMessageId);
                if ($existingMessage !== null && $existingMessage->consultation_id === $consultation->id) {
                    return $existingMessage;
                }
            }

            $message = $this->createMessage($actor, $consultation, $data, $attachmentId);
            Cache::put($messageIdKey, $message->id, now()->addSeconds(self::MESSAGE_DEDUPE_TTL_SECONDS));

            return $message;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createMessage(User $actor, Consultation $consultation, array $data, ?int $attachmentId): ConsultationMessage
    {
        return DB::transaction(function () use ($actor, $consultation, $data, $attachmentId): ConsultationMessage {
            $consultation = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if ($consultation->requiresAdminAssignment() && ! $this->isParticipant($consultation, $actor)) {
                throw ApiException::forbidden();
            }
            if (in_array($consultation->status, self::TERMINAL_CONSULTATION_STATUSES, true)
                || (! $consultation->requiresAdminAssignment() && $this->isDocumentSupport($consultation) && $consultation->accepted_at?->lte(now()->subDay()))) {
                throw ApiException::conflict('This discussion is closed.', 'CHAT_CLOSED');
            }
            if ($consultation->consultationType?->code === 'chat') {
                if (! in_array($consultation->status, ['accepted', 'active'], true)) {
                    throw ApiException::conflict('This chat is available after the advocate accepts.', 'CHAT_NOT_OPEN');
                }

                if (! $this->isDocumentSupport($consultation) && ! empty($data['body']) && $actor->id === $consultation->customer_id
                    && ConsultationMessage::query()->where('consultation_id', $consultation->id)
                        ->where('sender_user_id', $actor->id)->whereNotNull('body')->count() >= 3) {
                    throw ApiException::conflict('You have used both follow-up questions.', 'CHAT_FOLLOW_UP_LIMIT');
                }
            }

            $message = ConsultationMessage::query()->create([
                'consultation_id' => $consultation->id,
                'sender_type' => $this->senderType($consultation, $actor),
                'sender_user_id' => $actor->id,
                'body' => $data['body'] ?? null,
                'attachment_id' => $attachmentId,
                'is_read' => false,
                'sent_at' => now(),
            ]);

            if ($attachmentId !== null && $actor->id === $consultation->customer_id
                && data_get($consultation->metadata, 'requested_documents') !== null) {
                $consultation->update(['metadata' => [...$consultation->metadata, 'requested_documents' => null]]);
            }

            event(new MessageSent($consultation->id, [
                'message_id' => $message->id,
                'consultation_public_id' => $consultation->public_id,
                'sender_type' => $message->sender_type,
                'sender_user_id' => $actor->id,
                'body' => $message->body,
                'attachment_id' => $attachmentId,
                'sent_at' => $message->sent_at?->toIso8601String(),
            ]));
            $recipient = $actor->id === $consultation->customer_id
                ? $consultation->lawyerProfile?->user
                : $consultation->customer;
            if ($recipient && $recipient->id !== $actor->id) {
                $this->notificationService->notify(
                    $recipient, 'consultation.message', 'New private message',
                    'Open your consultation to read it.',
                    ['consultation_id' => $consultation->public_id, 'message_id' => $message->id],
                );
            }

            if ($consultation->consultationType?->code === 'chat' && ! $this->isDocumentSupport($consultation)
                && $actor->id === $consultation->lawyerProfile?->user_id
                && $consultation->messages()->where('sender_user_id', $consultation->customer_id)
                    ->whereNotNull('body')->count() >= 3) {
                $this->completeDiscussion($consultation);
            }

            return $message;
        });
    }

    public function markMessageRead(Consultation $consultation, ConsultationMessage $message, User $actor): ConsultationMessage
    {
        if ($message->consultation_id !== $consultation->id) {
            throw ApiException::notFound('Message not found in this consultation.');
        }

        if (! $this->isParticipant($consultation, $actor) || $message->sender_user_id === $actor->id) {
            throw ApiException::forbidden('You may only mark a message from the other party as read.');
        }

        $message->update(['is_read' => true]);

        return $message->fresh();
    }

    /**
     * @return LengthAwarePaginator<ConsultationMessage>
     */
    public function messages(Consultation $consultation)
    {
        return ConsultationMessage::query()
            ->with('attachment')
            ->where('consultation_id', $consultation->id)
            ->latest('sent_at')
            ->latest('id')
            ->paginate((int) config('api.pagination.default_per_page', 20));
    }

    /**
     * @return Collection<int, ConsultationNote>
     */
    public function notes(Consultation $consultation, User $actor)
    {
        return ConsultationNote::query()
            ->with('author')
            ->where('consultation_id', $consultation->id)
            ->when(! $actor->hasAnyRole(['admin', 'staff', 'finance']), function (Builder $query) use ($actor): void {
                $query->where(function (Builder $q) use ($actor): void {
                    $q->where('is_private', false)->orWhere('author_id', $actor->id);
                });
            })
            ->latest()
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addNote(User $actor, Consultation $consultation, array $data): ConsultationNote
    {
        if (! $actor->hasAnyRole(['admin', 'staff'])) {
            $profile = $actor->lawyerProfile;
            if ($profile === null || $profile->id !== $consultation->lawyer_profile_id) {
                throw ApiException::forbidden('Only the assigned lawyer may add notes.');
            }
        }

        return ConsultationNote::query()->create([
            'consultation_id' => $consultation->id,
            'author_id' => $actor->id,
            'note' => $data['note'],
            'is_private' => $data['is_private'] ?? true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function review(User $customer, Consultation $consultation, array $data): ConsultationReview
    {
        if ($consultation->customer_id !== $customer->id) {
            throw ApiException::forbidden();
        }

        if ($consultation->status !== 'completed' || $consultation->lawyer_profile_id === null) {
            throw ApiException::conflict('Only completed consultations can be reviewed.', 'CONSULTATION_NOT_COMPLETED');
        }

        return DB::transaction(function () use ($customer, $consultation, $data): ConsultationReview {
            $review = ConsultationReview::query()->create([
                'consultation_id' => $consultation->id,
                'customer_id' => $customer->id,
                'lawyer_profile_id' => $consultation->lawyer_profile_id,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
                'status' => 'pending',
            ]);

            $reviews = ConsultationReview::query()
                ->where('lawyer_profile_id', $consultation->lawyer_profile_id)
                ->where('status', 'published');

            LawyerProfile::query()->where('id', $consultation->lawyer_profile_id)->update([
                'average_rating' => (float) (clone $reviews)->avg('rating'),
            ]);

            return $review;
        });
    }

    public function assertCallActionAllowed(Consultation $consultation): void
    {
        if (in_array($consultation->status, self::TERMINAL_CONSULTATION_STATUSES, true)) {
            throw ApiException::conflict('Call actions are not available for a closed consultation.', 'CONSULTATION_CLOSED');
        }
    }

    public function currentCallSession(Consultation $consultation): ?CallSession
    {
        return CallSession::query()
            ->where('consultation_id', $consultation->id)
            ->whereIn('status', ['ringing', 'connected'])
            ->latest('id')
            ->first();
    }

    private function activeCallSession(Consultation $consultation, string $notFoundMessage): CallSession
    {
        $session = $this->currentCallSession($consultation);
        if ($session !== null) {
            return $session;
        }

        $latest = CallSession::query()
            ->where('consultation_id', $consultation->id)
            ->latest('id')
            ->first();

        if ($latest !== null && in_array($latest->status, ['ended', 'failed', 'missed'], true)) {
            throw ApiException::conflict('This call is already closed.', 'CALL_NOT_ALLOWED');
        }

        throw ApiException::notFound($notFoundMessage);
    }

    public function inviteCall(User $actor, Consultation $consultation, array $signal = []): CallSession
    {
        return DB::transaction(function () use ($actor, $consultation, $signal): CallSession {
            $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if (data_get($locked->metadata, 'callback_pending')
                && $this->canReplaceUnstartedCall($locked)
                && $this->callbackDeadline($locked)?->isFuture() === false) {
                throw ApiException::conflict('The callback window has expired.', 'CALLBACK_EXPIRED');
            }
            if ($locked->requiresAdminAssignment()) {
                if (! $locked->lawyer_profile_id || ! $this->isParticipant($locked, $actor)) {
                    throw ApiException::forbidden();
                }
                if (($signal['mode'] ?? 'audio') !== 'audio' || $this->currentCallSession($locked)) {
                    throw ApiException::conflict('Only one order voice call can be open.', 'CALL_NOT_ALLOWED');
                }
                $session = $this->inviteLockedCall($actor, $locked, [...$signal, 'mode' => 'audio']);
                $recipient = $actor->id === $locked->customer_id ? $locked->lawyerProfile->user : $locked->customer;
                $this->notificationService->notify($recipient, 'order.call', 'Incoming order call',
                    'Open the order workspace to answer.', ['consultation_id' => $locked->public_id, 'call' => $session->public_id]);

                return $session;
            }
            if ($actor->id !== $locked->lawyerProfile?->user_id) {
                throw ApiException::forbidden('Only the assigned advocate can start a call.');
            }
            $mode = match ($locked->consultationType?->code) {
                'voice' => 'audio',
                'video' => 'video',
                default => throw ApiException::forbidden('This consultation does not include a call.'),
            };
            if (($signal['mode'] ?? $mode) !== $mode) {
                throw ApiException::forbidden('The call must match the booked consultation type.');
            }
            $signal['mode'] = $mode;
            $session = $this->inviteLockedCall($actor, $locked, $signal);
            if ($session->status === 'ringing' && ! empty($signal['sdp'])) {
                $meta = $locked->metadata ?? [];
                unset($meta['callback_requested_at'], $meta['missed_at']);
                $locked->update(['metadata' => $meta]);
                if (config('services.fcm.project') && config('services.fcm.account')) {
                    DB::afterCommit(function () use ($locked, $mode, $session): void {
                        try {
                            $this->notificationService->notify($locked->customer, 'call.incoming', 'Incoming '.$mode.' call',
                                'Open LawQik to answer.', ['call' => $session->public_id], 'push');
                        } catch (\Throwable $error) {
                            report($error);
                        }
                    });
                }
            }
            if (data_get($locked->metadata, 'callback_pending') && ! empty($signal['sdp'])
                && $actor->id === $locked->lawyerProfile?->user_id) {
                $locked->update(['metadata' => array_merge($locked->metadata, ['callback_pending' => false])]);
            }

            return $session;
        });
    }

    private function inviteLockedCall(User $actor, Consultation $consultation, array $signal): CallSession
    {
        if (! $this->isParticipant($consultation, $actor)) {
            throw ApiException::forbidden();
        }

        $this->assertCallActionAllowed($consultation);

        if (! in_array($consultation->status, ['accepted', 'active'], true)) {
            throw ApiException::conflict('Calls are only available for accepted consultations.', 'CALL_NOT_ALLOWED');
        }

        $existing = $this->currentCallSession($consultation);
        if ($existing !== null) {
            if (! empty($signal['sdp'])) {
                $metadata = $existing->metadata ?? [];
                $metadata['offer_sdp'] = $signal['sdp'];
                $metadata['invited_at'] = now()->timestamp;
                unset($metadata['answer_sdp']);
                $metadata['initiator_id'] = $actor->id;
                if (! empty($signal['mode'])) {
                    $metadata['mode'] = $signal['mode'];
                }
                $existing->update(['metadata' => $metadata]);
                event(new CallSignaling($consultation->id, 'CallInvited', [
                    'call_public_id' => $existing->public_id,
                    'room_name' => $existing->room_name,
                    'initiator_id' => $actor->id,
                    'type' => 'offer',
                    'mode' => $metadata['mode'] ?? 'audio',
                    'sdp' => $signal['sdp'],
                ]));
            }

            return $existing;
        }

        return DB::transaction(function () use ($actor, $consultation, $signal): CallSession {
            $attempt = (int) CallSession::query()->where('consultation_id', $consultation->id)->max('attempt_no') + 1;
            $session = CallSession::query()->create([
                'public_id' => (string) Str::ulid(),
                'consultation_id' => $consultation->id,
                'attempt_no' => $attempt,
                'provider' => 'webrtc',
                'room_name' => 'consultation-'.$consultation->public_id.'-'.$attempt,
                'status' => 'ringing',
                'recording_enabled' => false,
                'ice_servers_snapshot' => [],
                'metadata' => [
                    'offer_sdp' => $signal['sdp'] ?? null,
                    'invited_at' => now()->timestamp,
                    'initiator_id' => $actor->id,
                    'mode' => $signal['mode'] ?? 'audio',
                ],
            ]);

            foreach ([$consultation->customer_id, $consultation->lawyerProfile?->user_id] as $userId) {
                if ($userId !== null) {
                    CallParticipant::query()->create([
                        'call_session_id' => $session->id,
                        'user_id' => $userId,
                        'role' => $userId === $consultation->customer_id ? 'customer' : 'lawyer',
                    ]);
                }
            }

            event(new CallSignaling($consultation->id, 'CallInvited', [
                'call_public_id' => $session->public_id,
                'room_name' => $session->room_name,
                'initiator_id' => $actor->id,
                'type' => 'offer',
                'mode' => $signal['mode'] ?? 'audio',
                'sdp' => $signal['sdp'] ?? null,
            ]));

            return $session;
        });
    }

    public function answerCall(User $actor, Consultation $consultation, array $signal = []): CallSession
    {
        if (! $this->isParticipant($consultation, $actor) || (! $consultation->requiresAdminAssignment() && $actor->id !== $consultation->customer_id)) {
            throw ApiException::forbidden();
        }
        $this->assertCallActionAllowed($consultation);

        return DB::transaction(function () use ($actor, $consultation, $signal): CallSession {
            $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            $this->assertCallActionAllowed($locked);
            $session = $this->activeCallSession($locked, 'No active call invitation.');
            if (! $this->isParticipant($locked, $actor) || (int) data_get($session->metadata, 'initiator_id') === $actor->id) {
                throw ApiException::forbidden();
            }
            if (isset($signal['session_id']) && $signal['session_id'] !== $session->public_id) {
                throw ApiException::conflict('Call changed.', 'CALL_NOT_ALLOWED');
            }
            $metadata = $session->metadata ?? [];
            if ($session->status === 'connected' && isset($metadata['answer_sdp']) && $metadata['answer_sdp'] === ($signal['sdp'] ?? null)) {
                return $session;
            }
            $reconnect = $session->status === 'connected'
                && ! empty($metadata['offer_sdp'])
                && empty($metadata['answer_sdp']);
            if ($session->status !== 'ringing' && ! $reconnect) {
                throw ApiException::conflict('This call invitation is no longer answerable.', 'CALL_NOT_ALLOWED');
            }

            $metadata['answer_sdp'] = $signal['sdp'] ?? null;
            $session->update([
                'metadata' => $metadata,
                ...($reconnect ? [] : [
                    'status' => 'connected',
                    'started_at' => now(),
                    'connected_at' => now(),
                ]),
            ]);
            CallParticipant::query()->where('call_session_id', $session->id)->where('user_id', $actor->id)
                ->update(['joined_at' => now()]);

            event(new CallSignaling($locked->id, 'CallAnswered', [
                'call_public_id' => $session->public_id,
                'user_id' => $actor->id,
                'type' => 'answer',
                'sdp' => $signal['sdp'] ?? null,
            ]));

            return $session->fresh();
        });
    }

    public function expireRingingCalls(): void
    {
        CallSession::query()->where('status', 'ringing')->eachById(function (CallSession $call) {
            if (($call->metadata['invited_at'] ?? PHP_INT_MAX) > now()->subSeconds(90)->timestamp) {
                return;
            }
            DB::transaction(function () use ($call) {
                $row = Consultation::query()->lockForUpdate()->findOrFail($call->consultation_id);
                $current = $call->fresh();
                if ($current->status !== 'ringing' || ($current->metadata['invited_at'] ?? PHP_INT_MAX) > now()->subSeconds(90)->timestamp) {
                    return;
                }
                $current->update(['status' => 'missed', 'ended_at' => now()]);
                $row->update(['metadata' => array_merge($row->metadata ?? [], ['missed_at' => now()->toIso8601String()])]);
                if ($row->requiresAdminAssignment()) {
                    $callee = (int) data_get($current->metadata, 'initiator_id') === $row->customer_id ? $row->lawyerProfile?->user : $row->customer;
                    if ($callee) {
                        $this->notificationService->notify($callee, 'call.missed', 'Missed order call',
                            'Open the order workspace to call back.', ['consultation_id' => $row->public_id]);
                    }

                    return;
                }
                $this->notificationService->notify($row->customer, 'call.missed', 'Missed consultation call',
                    'Request a callback in Consult.', ['consultation' => $row->public_id]);
            });
        });
    }

    public function declineCall(User $actor, Consultation $consultation): CallSession
    {
        $this->assertCallActionAllowed($consultation);

        $session = $this->activeCallSession($consultation, 'No active call invitation.');

        if ($session->status !== 'ringing') {
            throw ApiException::conflict('This call invitation is no longer declinable.', 'CALL_NOT_ALLOWED');
        }

        $session->update(['status' => 'missed', 'ended_at' => now()]);
        event(new CallSignaling($consultation->id, 'CallDeclined', [
            'call_public_id' => $session->public_id,
            'user_id' => $actor->id,
        ]));

        return $session->fresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function relayIceCandidate(User $actor, Consultation $consultation, array $payload): void
    {
        if (! $this->isParticipant($consultation, $actor)) {
            throw ApiException::forbidden();
        }

        $this->assertCallActionAllowed($consultation);

        $this->activeCallSession($consultation, 'No active call session.');

        event(new CallSignaling($consultation->id, 'IceCandidate', [
            'user_id' => $actor->id,
            'candidate' => $payload['candidate'] ?? null,
        ]));
    }

    public function endCall(Consultation $consultation, ?User $actor = null, ?string $expectedSession = null): CallSession
    {
        return DB::transaction(function () use ($consultation, $actor, $expectedSession): CallSession {
            $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if ($actor && ! $this->isParticipant($locked, $actor)) {
                throw ApiException::forbidden();
            }
            $this->assertCallActionAllowed($locked);

            $session = $this->activeCallSession($locked, 'No active call session.');
            if ($expectedSession && $expectedSession !== $session->public_id) {
                throw ApiException::conflict('Call changed.', 'CALL_NOT_ALLOWED');
            }
            $endedAt = now();
            $seconds = $session->connected_at === null
                ? 0
                : max(0, (int) $session->connected_at->diffInSeconds($endedAt));
            $session->update([
                'status' => 'ended',
                'ended_at' => $endedAt,
                'duration_seconds' => $seconds,
            ]);

            event(new CallSignaling($locked->id, 'CallEnded', [
                'call_public_id' => $session->public_id,
                'duration_seconds' => $seconds,
            ]));

            return $session->fresh();
        });
    }

    public function recordConsent(User $actor, Consultation $consultation): CallParticipant
    {
        $session = CallSession::query()->where('consultation_id', $consultation->id)->latest('id')->firstOrFail();
        $participant = CallParticipant::query()
            ->where('call_session_id', $session->id)
            ->where('user_id', $actor->id)
            ->firstOrFail();

        $participant->update(['recording_consented_at' => now()]);

        return $participant->fresh();
    }

    private function senderType(Consultation $consultation, User $actor): string
    {
        if ($consultation->customer_id === $actor->id) {
            return 'customer';
        }

        if ($consultation->lawyerProfile?->user_id === $actor->id) {
            return 'lawyer';
        }

        return 'admin';
    }
}
