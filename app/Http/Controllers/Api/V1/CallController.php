<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IceCandidateRequest;
use App\Models\CallSession;
use App\Models\Consultation;
use App\Services\ConsultationService;
use App\Services\TurnCredentialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CallController extends Controller
{
    public function __construct(
        private readonly ConsultationService $consultationService,
        private readonly TurnCredentialService $turnCredentialService,
    ) {}

    public function followUp(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $data = $request->validate([
            'action' => ['required', 'in:callback,summary'],
            'summary' => ['required_if:action,summary', 'string', 'max:5000'],
        ]);
        $actor = $request->user();
        return \Illuminate\Support\Facades\DB::transaction(function () use ($actor, $consultation, $data) {
            $row = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            $meta = $row->metadata ?? [];
            if ($data['action'] === 'summary') {
                abort_unless($row->lawyerProfile?->user_id === $actor->id && in_array($row->status, ['active', 'completed'], true), 403);
                $meta['written_summary'] = $data['summary'];
                $recipient = $row->customer;
                $title = 'Your consultation summary is available';
            } else {
                abort_unless($row->customer_id === $actor->id && $row->lawyerProfile
                    && in_array($row->status, ['accepted', 'active'], true)
                    && in_array($row->consultationType->code, ['voice', 'video'], true), 403);
                if (! empty($meta['callback_requested_at'])) {
                    return ApiResponse::success(['saved' => true]);
                }
                $meta['callback_requested_at'] = now()->toIso8601String();
                $recipient = $row->lawyerProfile->user;
                $title = 'Your client requested a callback';
            }
            $row->update(['metadata' => $meta]);
            app(\App\Services\NotificationService::class)->notify($recipient, 'consultation.'.$data['action'], $title,
                'Open Consult for details.', ['consultation' => $row->public_id]);
            return ApiResponse::success(['saved' => true]);
        });
    }

    public function incoming(Request $request): JsonResponse
    {
        $call = CallSession::query()->where('status', 'ringing')
            ->whereHas('consultation', fn ($query) => $query
                ->where('customer_id', $request->user()->id)
                ->whereIn('status', ['accepted', 'active']))
            ->with('consultation.lawyerProfile.user')->latest('id')->first();
        if (! $call || $call->consultation->requiresAdminAssignment() || empty($call->metadata['offer_sdp'])
            || ($call->metadata['invited_at'] ?? 0) < now()->subSeconds(90)->timestamp
            || ($call->metadata['initiator_id'] ?? null) !== $call->consultation->lawyerProfile?->user_id) {
            return ApiResponse::success([]);
        }
        $consultation = $call->consultation;

        return ApiResponse::success([
            'call' => $call->public_id,
            'consultation' => $consultation->public_id,
            'lawyer' => $consultation->lawyer_profile_id,
            'name' => $consultation->lawyerProfile->user->name,
            'video' => ($call->metadata['mode'] ?? '') === 'video',
            'duration' => $consultation->expected_duration_minutes,
        ]);
    }

    public function audioOnly(Request $request, Consultation $consultation): JsonResponse
    {
        abort_unless($this->consultationService->isParticipant($consultation, $request->user()), 403);
        $session = $this->consultationService->currentCallSession($consultation);
        abort_unless($session?->status === 'connected' && $consultation->consultationType->code === 'video', 409);
        CallSession::query()->whereKey($session->id)->where('status', 'connected')->update(['metadata->audio_only' => true]);

        return ApiResponse::success(['audio_only' => true]);
    }

    public function session(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);

        return ApiResponse::success($this->serializeSession($this->consultationService->currentCallSession($consultation)));
    }

    public function credentials(Request $request, Consultation $consultation): JsonResponse
    {
        $user = $request->user();
        $consultation->loadMissing('lawyerProfile');

        $isAssignedCustomer = $consultation->customer_id === $user->id;
        $isAssignedLawyer = $consultation->lawyerProfile?->user_id === $user->id;
        if (! $isAssignedCustomer && ! $isAssignedLawyer) {
            throw ApiException::forbidden();
        }

        $this->consultationService->assertCallActionAllowed($consultation);

        return ApiResponse::success([
            'room_name' => $consultation->callSessions()->latest('id')->value('room_name') ?? $consultation->public_id,
            'provider' => (string) config('webrtc.provider', 'webrtc'),
            ...$this->turnCredentialService->credentials($user->id),
            'recording_enabled' => $this->recordingAllowed($consultation),
            'can_record' => false,
        ]);
    }

    public function invite(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $signal = $request->validate([
            'sdp' => ['required', 'string', 'max:50000'],
            'type' => ['sometimes', 'string', 'in:offer'],
            'mode' => ['sometimes', 'string', 'in:audio,video'],
        ]);
        $session = $this->consultationService->inviteCall(
            $request->user(),
            $consultation,
            $signal,
        );

        return ApiResponse::success($this->serializeSession($session), 'Call invitation sent.', [], 201);
    }

    public function answer(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $signal = $request->validate([
            'sdp' => ['required', 'string', 'max:50000'],
            'type' => ['sometimes', 'string', 'in:answer'],
            'session_id' => ['sometimes','string','max:80'],
        ]);
        $session = $this->consultationService->answerCall(
            $request->user(),
            $consultation,
            $signal,
        );

        return ApiResponse::success($this->serializeSession($session), 'Call answered.');
    }

    public function decline(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $session = $this->consultationService->declineCall($request->user(), $consultation);

        return ApiResponse::success($this->serializeSession($session), 'Call declined.');
    }

    public function iceCandidate(
        Request $request,
        Consultation $consultation,
        IceCandidateRequest $formRequest,
    ): JsonResponse {
        $this->assertParticipant($request, $consultation);
        $this->consultationService->relayIceCandidate($request->user(), $consultation, $formRequest->validated());

        return ApiResponse::success(null, 'ICE candidate relayed.', [], 202);
    }

    public function end(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $session = $this->consultationService->endCall($consultation, $request->user(), $request->input('session_id'));

        return ApiResponse::success($this->serializeSession($session), 'Call ended.');
    }

    public function consent(Request $request, Consultation $consultation): JsonResponse
    {
        $this->assertParticipant($request, $consultation);
        $participant = $this->consultationService->recordConsent($request->user(), $consultation);

        return ApiResponse::success([
            'user_id' => $participant->user_id,
            'recording_consented_at' => $participant->recording_consented_at,
        ], 'Recording consent recorded.');
    }

    private function recordingAllowed(Consultation $consultation): bool
    {
        if (! (bool) config('webrtc.recording_enabled', false)) {
            return false;
        }

        $session = $consultation->callSessions()->latest('id')->first();
        if ($session === null) {
            return false;
        }

        /** @var array<int, int> $consentedUserIds */
        $consentedUserIds = $session->participants()
            ->whereNotNull('recording_consented_at')
            ->pluck('user_id')
            ->map(fn (mixed $userId): int => (int) $userId)
            ->all();
        $assignedLawyerUserId = $consultation->lawyerProfile?->user_id;

        return $assignedLawyerUserId !== null
            && in_array($consultation->customer_id, $consentedUserIds, true)
            && in_array($assignedLawyerUserId, $consentedUserIds, true);
    }

    private function assertParticipant(Request $request, Consultation $consultation): void
    {
        if (! $this->consultationService->isParticipant($consultation, $request->user())) {
            throw ApiException::forbidden();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeSession(?CallSession $session): ?array
    {
        if ($session === null) {
            return null;
        }

        return [
            'public_id' => $session->public_id,
            'attempt_no' => $session->attempt_no,
            'provider' => $session->provider,
            'room_name' => $session->room_name,
            'status' => $session->status,
            'recording_enabled' => $session->recording_enabled,
            'audio_only' => (bool) data_get($session->metadata, 'audio_only', false),
            'started_at' => $session->started_at,
            'connected_at' => $session->connected_at,
            'ended_at' => $session->ended_at,
            'duration_seconds' => $session->duration_seconds,
            'offer_sdp' => data_get($session->metadata ?? [], 'offer_sdp'),
            'answer_sdp' => data_get($session->metadata ?? [], 'answer_sdp'),
            'initiator_id' => data_get($session->metadata ?? [], 'initiator_id'),
            'outgoing' => (int) data_get($session->metadata,'initiator_id') === request()->user()->id,
        ];
    }
}
