<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\ConsultationPackage;
use App\Models\LawyerBusySlot;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use App\Models\User;
use App\Services\AssignmentSettingsService;
use App\Services\AuditService;
use App\Services\AvailabilityService;
use App\Services\CatalogService;
use App\Services\ConsultationService;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConsultationController extends Controller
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
        private readonly ConsultationService $consultationService,
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
        private readonly AssignmentSettingsService $assignmentSettings,
    ) {}

    public function activeSessions(): View
    {
        $sessions = Consultation::query()
            ->select(['id', 'public_id', 'consultation_type_id', 'status', 'started_at', 'accepted_at'])
            ->whereIn('status', ['accepted', 'active'])
            ->where(fn ($query) => $query->where('status', 'active')
                ->orWhereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))
            ->with(['consultationType:id,code,name', 'callSessions' => fn ($query) => $query
                ->select(['id', 'consultation_id', 'status', 'connected_at'])
                ->whereIn('status', ['ringing', 'connected'])->orderByDesc('id')])
            ->latest('accepted_at')->orderByDesc('id')->paginate(25);

        return view('admin.consultations.active-sessions', compact('sessions'));
    }

    public function index(Request $request, string $mode): View
    {
        $titles = [
            'appointment' => 'Appointments',
            'instant' => 'Instant consultation monitoring',
            'all' => 'Consultation history',
        ];
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $query = Consultation::query()
            ->with(['customer', 'lawyerProfile', 'consultationType', 'category'])
            ->when($mode !== 'all', fn ($builder) => $builder->where('mode', $mode))
            ->when($search !== '', fn ($builder) => $builder->where(function ($builder) use ($search): void {
                $builder->where('public_id', 'ilike', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($customerQuery) => $customerQuery
                        ->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%'))
                    ->orWhereHas('lawyerProfile', fn ($lawyerQuery) => $lawyerQuery->where('display_name', 'ilike', '%'.$search.'%'));
            }))
            ->when($request->integer('lawyer_profile_id') > 0, fn ($builder) => $builder->where('lawyer_profile_id', $request->integer('lawyer_profile_id')))
            ->when($status !== '', fn ($builder) => $builder->where('status', $status))
            ->latest();

        $consultations = $query->paginate(25)->withQueryString();

        return view('admin.consultations.index', [
            'consultations' => $consultations,
            'mode' => $mode,
            'title' => $titles[$mode] ?? 'Consultations',
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(Consultation $consultation): View
    {
        $consultation->load([
            'customer',
            'lawyerProfile',
            'consultationType',
            'category',
            'subcategory',
            'offers.lawyerProfile',
            'events',
            'notes',
            'payments',
            'review',
        ]);

        $messages = request()->user()->hasRole('admin')
            ? $consultation->messages()->with('sender')->orderBy('id')->paginate(25, pageName: 'chat_page')->fragment('chat-history')
            : null;
        if ($messages !== null) {
            $this->auditService->record('consultation.chat_reviewed', Consultation::class, $consultation->id);
        }

        return view('admin.consultations.show', [
            'messages' => $messages,
            'consultation' => $consultation,
            'lawyers' => $consultation->requiresAdminAssignment()
                ? LawyerProfile::with(['user','expertise.subcategory'])->orderBy('display_name')->get()
                : LawyerProfile::query()
                ->whereIn('id', $this->eligibleLawyerIds($consultation))
                ->orderBy('display_name')
                ->get(),
        ]);
    }

    public function cancel(Request $request, Consultation $consultation): RedirectResponse
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', 'max:80'],
            'reason_text' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $this->consultationService->cancel(auth()->user(), $consultation, $data);

        return back()->with('success', 'Consultation cancelled by administrator.');
    }

    public function reassign(Request $request, Consultation $consultation): RedirectResponse
    {
        $data = $request->validate([
            'lawyer_profile_id' => ['required', 'exists:lawyer_profiles,id'],
        ]);

        if (! $consultation->requiresAdminAssignment()) {
            $this->assertManualAssignmentEnabled();
        }
        $this->assertReassignableStatus($consultation);

        $lawyer = LawyerProfile::query()->findOrFail((int) $data['lawyer_profile_id']);
        $this->assertLawyerEligible($consultation, $lawyer);

        DB::transaction(function () use ($consultation, $lawyer, $request): void {
            $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if ($locked->requiresAdminAssignment()) {
                abort_unless((int) $locked->lawyer_profile_id === $request->integer('previous_lawyer_id'), 409, 'Assignment changed. Refresh the order before replacing a lawyer.');
                abort_if($locked->lawyer_profile_id === $lawyer->id || $this->consultationService->currentCallSession($locked), 409, 'Choose another lawyer after ending any call.');
                $lawyer = LawyerProfile::lockForUpdate()->findOrFail($lawyer->id);
            }
            $this->assertReassignableStatus($locked);
            $this->assertLawyerEligible($locked, $lawyer);
            $this->performReassignment($locked, $lawyer, $request->user());
        });

        return back()->with('success', 'Lawyer assigned. Both participants have been notified.');
    }

    public function extend(Request $request, Consultation $consultation): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ]);

        $newDuration = (int) $consultation->expected_duration_minutes + (int) $data['minutes'];

        if (! in_array($newDuration, ConsultationPackage::ALLOWED_DURATIONS, true)) {
            throw ValidationException::withMessages([
                'minutes' => 'The extended session must total 15, 30 or 45 minutes.',
            ]);
        }

        $before = $consultation->expected_duration_minutes;
        $consultation->increment('expected_duration_minutes', (int) $data['minutes']);

        $this->auditService->record('consultation.extended', Consultation::class, $consultation->id,
            ['expected_duration_minutes' => $before], ['expected_duration_minutes' => $consultation->fresh()->expected_duration_minutes], auth()->user());

        return back()->with('success', 'Consultation duration extended.');
    }

    private function assertManualAssignmentEnabled(): void
    {
        if (! $this->assignmentSettings->bool('assignment.manual_assignment_enabled', true)) {
            throw ApiException::forbidden('Manual assignment is disabled.');
        }
    }

    private function assertReassignableStatus(Consultation $consultation): void
    {
        if ($consultation->requiresAdminAssignment() && in_array($consultation->status, ['accepted','active','awaiting_assignment','offer_sent','waiting_customer_decision'],true)) {
            abort_unless($consultation->payments()->whereIn('status',['captured','partially_refunded'])->exists(),409,'Payment must be captured before assignment.');
            return;
        }
        if (! in_array($consultation->status, self::REASSIGNABLE_STATUSES, true)) {
            throw ApiException::conflict('This consultation cannot be reassigned.', 'CONSULTATION_NOT_REASSIGNABLE');
        }
    }

    private function assertLawyerEligible(Consultation $consultation, LawyerProfile $lawyer): void
    {
        if ($consultation->requiresAdminAssignment()) {
            abort_unless($lawyer->verification_status === 'approved' && $lawyer->is_active
                && $lawyer->user?->status === 'active' && $lawyer->user->hasRole('lawyer')
                && $lawyer->user_id !== $consultation->customer_id, 422, 'Choose an approved, active lawyer.');
            return;
        }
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
            ->whereHas('user', fn (Builder $builder) => $builder->where('status', 'active'))
            ->where(fn (Builder $builder) => $builder->whereNull('consultation_modes')
                ->orWhereJsonContains('consultation_modes', $consultation->consultationType->code));

        if ($consultation->mode === 'instant') {
            $query->where('accepts_instant', true)->whereHas('expertise', fn (Builder $builder) => $builder
                ->where('subcategory_id', $consultation->subcategory_id)
                ->where('is_active', true))
                ->whereHas('presence', fn (Builder $builder) => $builder->where('status', 'online'));
        }
        $customServiceId = (int) data_get($consultation->metadata, 'custom_service_id');
        if ($customServiceId > 0) {
            $query->whereJsonContains('offered_service_ids', $customServiceId);
        }
        $document = data_get($consultation->price_snapshot, 'rules.document_review.type');
        $documentKey = is_string($document)
            ? CatalogService::documentPreference($document, (int) $consultation->subcategory_id)
            : null;

        $start = CarbonImmutable::parse($consultation->scheduled_at ?? now());
        $end = $start->addMinutes(max(1, (int) $consultation->expected_duration_minutes));

        return $query->get()
            ->filter(function (LawyerProfile $profile) use ($consultation, $start, $end, $documentKey): bool {
                $presence = $profile->presence;
                if (($documentKey !== null && ! $profile->offers($documentKey))
                    || (data_get($consultation->metadata, 'free_chat') && ! $profile->offers('free_chat'))) {
                    return false;
                }

                if ($consultation->mode === 'instant') {
                    if ($presence === null
                        || $presence->status !== 'online'
                        || ! AvailabilityService::isFresh($presence)
                        || $presence->current_load >= $presence->max_concurrent) {
                        return false;
                    }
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
            $consultation->offers()->whereIn('status', ['offered', 'wait_requested'])->update([
                'status' => 'cancelled', 'responded_at' => now(),
            ]);
            if ($lawyerChanged && ! $consultation->requiresAdminAssignment()) {
                if ($previousLawyerId !== null) {
                    if ($consultation->mode === 'instant' && $from === 'accepted') {
                        LawyerPresence::query()
                            ->where('lawyer_profile_id', $previousLawyerId)
                            ->where('current_load', '>', 0)
                            ->decrement('current_load');
                    }
                    DB::table('lawyer_busy_slots')->where('consultation_id', $consultation->id)->delete();
                }

                if ($consultation->mode === 'instant') {
                    LawyerPresence::query()->where('lawyer_profile_id', $lawyer->id)->increment('current_load');
                }
            }

            $manual = $consultation->requiresAdminAssignment();
            $newStatus = $manual && $from === 'active' ? 'active' : 'accepted';
            $consultation->update([
                'lawyer_profile_id' => $lawyer->id,
                'status' => $newStatus,
                ...($manual ? ['expires_at'=>null, 'metadata'=>[...($consultation->metadata ?? []),
                    'manual_assignment'=>true,'business_callback_pending'=>false,
                    'admin_assigned_at'=>now()->toIso8601String()]] : []),
                'accepted_at' => $consultation->accepted_at ?? now(),
                'assignment_attempts' => (int) $consultation->assignment_attempts + 1,
            ]);

            $fresh = $consultation->fresh();

            if ($lawyerChanged && ! $consultation->requiresAdminAssignment()) {
                $this->consultationService->addBusySlot($fresh);
            }

            $payload = [
                'lawyer_profile_id' => $lawyer->id,
                'previous_lawyer_profile_id' => $previousLawyerId,
            ];

            $this->consultationService->recordEvent($fresh, 'admin', $actor->id, 'reassigned', $from, $newStatus, $payload);
            $this->consultationService->recordEvent($fresh, 'admin', $actor->id, 'status_changed', $from, $newStatus);
            $this->consultationService->publishStatus($fresh, $from, $newStatus, [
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
                $manual ? 'Lawyer assigned to your order' : 'Consultation reassigned',
                $manual ? $lawyer->display_name.' has been assigned to order '.$fresh->public_id.'. Open Orders to chat, share files or call.' : 'Your consultation has been assigned to a lawyer.',
                $notificationData,
            );
            $this->notificationService->notify(
                $lawyer->user,
                'consultation.reassigned',
                $manual ? 'New order assigned to you' : 'Consultation assigned to you',
                $manual ? 'You have been assigned order '.$fresh->public_id.'. Open Orders to review the details and contact your client.' : 'An administrator assigned a consultation to you.',
                $notificationData,
            );

            return $fresh;
        });

        $this->auditService->record('consultation.reassigned', Consultation::class, $consultation->id,
            ['status' => $from, 'lawyer_profile_id' => $previousLawyerId],
            ['status' => $updated->status, 'lawyer_profile_id' => $lawyer->id],
            $actor,
        );

        return $updated;
    }
}
