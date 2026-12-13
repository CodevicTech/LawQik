<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelConsultationRequest;
use App\Http\Requests\Api\V1\RefundRequest;
use App\Http\Requests\Api\V1\ReviewVerificationRequest;
use App\Http\Resources\ConsultationResource;
use App\Http\Resources\LawyerProfileResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\RefundResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\WithdrawalRequestResource;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\ConsultationPackage;
use App\Models\ConsultationReview;
use App\Models\LawyerBusySlot;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WithdrawalRequest;
use App\Services\AdminService;
use App\Services\AssignmentSettingsService;
use App\Services\AuditService;
use App\Services\AvailabilityService;
use App\Services\ConsultationService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\PayoutService;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const REASSIGNABLE_STATUSES = [
        'awaiting_assignment',
        'offer_sent',
        'waiting_customer_decision',
        'accepted',
    ];

    public function __construct(
        private readonly AdminService $adminService,
        private readonly ConsultationService $consultationService,
        private readonly PaymentService $paymentService,
        private readonly PayoutService $payoutService,
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
        private readonly AssignmentSettingsService $assignmentSettings,
    ) {}

    public function dashboard(): JsonResponse
    {
        return ApiResponse::success($this->adminService->dashboard());
    }

    public function verifications(Request $request): JsonResponse
    {
        $profiles = LawyerProfile::query()
            ->with(['user', 'verificationDocuments'])
            ->when($request->string('status')->toString() !== '', fn ($query) => $query
                ->where('verification_status', $request->string('status')->toString()))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(LawyerProfileResource::collection($profiles)->response()->getData(true));
    }

    public function reviewVerification(
        Request $request,
        LawyerProfile $lawyer,
        ReviewVerificationRequest $formRequest,
    ): JsonResponse {
        $profile = $this->adminService->reviewVerification(
            $request->user(),
            $lawyer,
            (string) $formRequest->validated('decision'),
            $formRequest->validated('notes') === null ? null : (string) $formRequest->validated('notes'),
        );

        return ApiResponse::success(new LawyerProfileResource($profile->load('user')), 'Verification reviewed.');
    }

    public function users(Request $request): JsonResponse
    {
        $users = User::query()
            ->with('roles')
            ->when($request->string('search')->toString() !== '', function ($query) use ($request): void {
                $search = '%'.$request->string('search')->toString().'%';
                $query->where(fn ($q) => $q->where('name', 'ilike', $search)
                    ->orWhere('email', 'ilike', $search)
                    ->orWhere('phone_e164', 'ilike', $search));
            })
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(UserResource::collection($users)->response()->getData(true));
    }

    public function user(User $target): JsonResponse
    {
        return ApiResponse::success(new UserResource($target->load(['roles', 'customerProfile', 'lawyerProfile'])));
    }

    public function setUserStatus(Request $request, User $target): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,pending,suspended,banned'],
        ]);

        $target = $this->adminService->setUserStatus($request->user(), $target, (string) $data['status']);

        return ApiResponse::success(new UserResource($target), 'Account status updated.');
    }

    public function syncRoles(Request $request, User $target): JsonResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $target = $this->adminService->syncRoles($request->user(), $target, $data['roles']);

        return ApiResponse::success(new UserResource($target), 'Roles updated.');
    }

    public function reviews(Request $request): JsonResponse
    {
        $reviews = ConsultationReview::query()
            ->with(['customer', 'lawyerProfile'])
            ->when($request->string('status')->toString() !== '', fn ($query) => $query
                ->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success($reviews->toArray());
    }

    public function moderateReview(Request $request, ConsultationReview $review): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:hide,publish'],
        ]);

        $review = $this->adminService->moderateReview(
            $request->user(),
            $review,
            (string) $data['decision'],
        );

        return ApiResponse::success($review, 'Review moderated.');
    }

    public function consultations(Request $request): JsonResponse
    {
        $consultations = Consultation::query()
            ->with(['customer', 'lawyerProfile.user', 'consultationType'])
            ->when($request->string('status')->toString() !== '', fn ($query) => $query
                ->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(ConsultationResource::collection($consultations)->response()->getData(true));
    }

    public function consultation(Consultation $consultation): JsonResponse
    {
        return ApiResponse::success(new ConsultationResource($consultation->load([
            'customer',
            'lawyerProfile.user',
            'consultationType',
            'subcategory',
            'offers.lawyerProfile',
        ])));
    }

    public function forceCancel(
        Request $request,
        Consultation $consultation,
        CancelConsultationRequest $formRequest,
    ): JsonResponse {
        $consultation = $this->consultationService->cancel($request->user(), $consultation, $formRequest->validated());

        return ApiResponse::success(new ConsultationResource($consultation), 'Consultation cancelled by administrator.');
    }

    public function reassign(Request $request, Consultation $consultation): JsonResponse
    {
        $data = $request->validate([
            'lawyer_profile_id' => ['required', 'exists:lawyer_profiles,id'],
        ]);

        $this->assertManualAssignmentEnabled();
        $this->assertReassignableStatus($consultation);

        $lawyer = LawyerProfile::query()->findOrFail((int) $data['lawyer_profile_id']);
        $this->assertLawyerEligible($consultation, $lawyer);

        $updated = $this->performReassignment($consultation, $lawyer, $request->user());

        return ApiResponse::success(new ConsultationResource($updated), 'Consultation reassigned.');
    }

    public function extend(Request $request, Consultation $consultation): JsonResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ]);

        $newDuration = (int) $consultation->expected_duration_minutes + (int) $data['minutes'];

        if (! in_array($newDuration, ConsultationPackage::ALLOWED_DURATIONS, true)) {
            throw ApiException::validation(
                'The extended session must total 15, 30 or 45 minutes.',
                ['minutes' => ['The extended session must total 15, 30 or 45 minutes.']],
            );
        }

        $consultation->update([
            'expected_duration_minutes' => $newDuration,
        ]);

        return ApiResponse::success(new ConsultationResource($consultation->fresh()), 'Consultation duration extended.');
    }

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->with(['customer', 'consultation'])
            ->when($request->string('status')->toString() !== '', fn ($query) => $query
                ->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(PaymentResource::collection($payments)->response()->getData(true));
    }

    public function payment(Payment $payment): JsonResponse
    {
        return ApiResponse::success(new PaymentResource($payment->load(['customer', 'consultation'])));
    }

    public function capturePayment(Request $request, Payment $payment): JsonResponse
    {
        $payment = $this->paymentService->capture($payment, ['captured_by' => $request->user()->id]);

        return ApiResponse::success(new PaymentResource($payment), 'Payment captured.');
    }

    public function refundPayment(Request $request, Payment $payment, RefundRequest $formRequest): JsonResponse
    {
        $data = $formRequest->validated();
        $refund = $this->paymentService->refund(
            $payment,
            (int) $data['amount_minor'],
            (string) $data['reason'],
            $request->user(),
        );

        return ApiResponse::success(new RefundResource($refund), 'Refund processed.', [], 201);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $withdrawals = WithdrawalRequest::query()
            ->when($request->string('status')->toString() !== '', fn ($query) => $query
                ->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(
            WithdrawalRequestResource::collection($withdrawals)->response()->getData(true),
        );
    }

    public function reviewWithdrawal(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $withdrawal = $this->payoutService->reviewWithdrawal(
            $request->user(),
            $withdrawal,
            (string) $data['decision'],
            $data['notes'] ?? null,
        );

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal), 'Withdrawal reviewed.');
    }

    public function markWithdrawalPaid(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['sometimes', 'nullable', 'string', 'max:150'],
        ]);

        $withdrawal = $this->payoutService->markPaid(
            $request->user(),
            $withdrawal,
            $data['reference'] ?? null,
        );

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal), 'Withdrawal marked as paid.');
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $logs = AuditLog::query()->latest()->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success($logs->toArray());
    }

    public function webhookEvents(Request $request): JsonResponse
    {
        $events = WebhookEvent::query()
            ->when($request->string('provider')->toString() !== '', fn ($query) => $query
                ->where('provider', $request->string('provider')->toString()))
            ->latest('received_at')
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success($events->toArray());
    }

    public function settings(): JsonResponse
    {
        return ApiResponse::success($this->adminService->settings()->all());
    }

    public function updateSetting(Request $request, ?SystemSetting $setting = null): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required_without:setting', 'string', 'max:150'],
            'value' => ['required', 'array'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $key = $setting?->key ?? (string) $data['key'];
        $updated = $this->adminService->updateSetting($request->user(), $key, $data);

        return ApiResponse::success($updated, 'Setting updated.');
    }

    private function assertManualAssignmentEnabled(): void
    {
        if (! $this->assignmentSettings->bool('assignment.manual_assignment_enabled', true)) {
            throw ApiException::forbidden('Manual assignment is disabled.');
        }
    }

    private function assertReassignableStatus(Consultation $consultation): void
    {
        if (! in_array($consultation->status, self::REASSIGNABLE_STATUSES, true)) {
            throw ApiException::conflict('This consultation cannot be reassigned.', 'CONSULTATION_NOT_REASSIGNABLE');
        }
    }

    private function assertLawyerEligible(Consultation $consultation, LawyerProfile $lawyer): void
    {
        if (! in_array($lawyer->id, $this->eligibleLawyerIds($consultation), true)) {
            throw ApiException::conflict('The selected lawyer is not eligible for manual assignment.', 'LAWYER_NOT_ELIGIBLE');
        }
    }

    /**
     * @return array<int, int>
     */
    private function eligibleLawyerIds(Consultation $consultation): array
    {
        $query = LawyerProfile::query()
            ->with('presence')
            ->where('verification_status', 'approved')
            ->where('is_active', true)
            ->where('accepts_instant', true);

        if ($consultation->mode === 'instant') {
            $query->whereHas('expertise', fn (Builder $builder) => $builder
                ->where('subcategory_id', $consultation->subcategory_id)
                ->where('is_active', true))
                ->whereHas('presence', fn (Builder $builder) => $builder->where('status', 'online'));
        }

        $start = CarbonImmutable::parse($consultation->scheduled_at ?? now());
        $end = $start->addMinutes(max(1, (int) $consultation->expected_duration_minutes));

        return $query->get()
            ->filter(function (LawyerProfile $profile) use ($consultation, $start, $end): bool {
                $presence = $profile->presence;

                if ($consultation->mode === 'instant') {
                    if ($presence === null
                        || $presence->status !== 'online'
                        || ! AvailabilityService::isFresh($presence)
                        || $presence->current_load >= $presence->max_concurrent) {
                        return false;
                    }
                } elseif ($presence !== null
                    && ($presence->status !== 'online'
                        || ! AvailabilityService::isFresh($presence)
                        || $presence->current_load >= $presence->max_concurrent)) {
                    return false;
                }

                return ! LawyerBusySlot::query()
                    ->where('lawyer_profile_id', $profile->id)
                    ->where(fn (Builder $builder) => $builder
                        ->whereNull('consultation_id')
                        ->orWhere('consultation_id', '!=', $consultation->id))
                    ->whereRaw("during && tstzrange(?, ?, '[)')", [
                        $start->toIso8601String(),
                        $end->toIso8601String(),
                    ])
                    ->exists();
            })
            ->pluck('id')
            ->map(fn (int $id): int => $id)
            ->all();
    }

    private function performReassignment(Consultation $consultation, LawyerProfile $lawyer, User $actor): Consultation
    {
        $previousLawyerId = $consultation->lawyer_profile_id;
        $from = $consultation->status;
        $lawyerChanged = $previousLawyerId !== $lawyer->id;

        $updated = DB::transaction(function () use ($consultation, $lawyer, $actor, $from, $previousLawyerId, $lawyerChanged): Consultation {
            if ($lawyerChanged) {
                if ($previousLawyerId !== null) {
                    LawyerPresence::query()
                        ->where('lawyer_profile_id', $previousLawyerId)
                        ->where('current_load', '>', 0)
                        ->decrement('current_load');
                    DB::table('lawyer_busy_slots')->where('consultation_id', $consultation->id)->delete();
                }

                LawyerPresence::query()->where('lawyer_profile_id', $lawyer->id)->increment('current_load');
            }

            $consultation->update([
                'lawyer_profile_id' => $lawyer->id,
                'status' => 'accepted',
                'accepted_at' => $consultation->accepted_at ?? now(),
                'assignment_attempts' => (int) $consultation->assignment_attempts + 1,
            ]);

            $fresh = $consultation->fresh();

            if ($lawyerChanged) {
                $this->consultationService->addBusySlot($fresh);
            }

            $payload = [
                'lawyer_profile_id' => $lawyer->id,
                'previous_lawyer_profile_id' => $previousLawyerId,
            ];

            $this->consultationService->recordEvent($fresh, 'admin', $actor->id, 'reassigned', $from, 'accepted', $payload);
            $this->consultationService->recordEvent($fresh, 'admin', $actor->id, 'status_changed', $from, 'accepted');
            $this->consultationService->publishStatus($fresh, $from, 'accepted', [
                new PrivateChannel('lawyer.'.$lawyer->id),
            ]);
            $this->consultationService->publishAssignmentStatus($fresh, 'accepted', 'A lawyer was assigned by an administrator.', [
                'lawyer_profile_id' => $lawyer->id,
            ]);

            $notificationData = [
                'consultation_id' => $fresh->public_id,
                'lawyer_profile_id' => $lawyer->id,
            ];

            $this->notificationService->notify(
                $fresh->customer,
                'consultation.reassigned',
                'Consultation reassigned',
                'Your consultation has been assigned to a lawyer.',
                $notificationData,
            );
            $this->notificationService->notify(
                $lawyer->user,
                'consultation.reassigned',
                'Consultation assigned to you',
                'An administrator assigned a consultation to you.',
                $notificationData,
            );

            return $fresh;
        });

        $this->auditService->record('consultation.reassigned', Consultation::class, $consultation->id,
            ['status' => $from, 'lawyer_profile_id' => $previousLawyerId],
            ['status' => 'accepted', 'lawyer_profile_id' => $lawyer->id],
            $actor,
        );

        return $updated;
    }
}
