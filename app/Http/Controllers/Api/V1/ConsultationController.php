<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelConsultationRequest;
use App\Http\Requests\Api\V1\CreateAppointmentRequest;
use App\Http\Requests\Api\V1\CreateInstantConsultationRequest;
use App\Http\Requests\Api\V1\CreateNoteRequest;
use App\Http\Requests\Api\V1\CreateReviewRequest;
use App\Http\Requests\Api\V1\RespondOfferRequest;
use App\Http\Requests\Api\V1\SendMessageRequest;
use App\Http\Requests\Api\V1\UploadDocumentRequest;
use App\Http\Requests\Api\V1\WaitDecisionRequest;
use App\Http\Resources\ConsultationMessageResource;
use App\Http\Resources\ConsultationOfferResource;
use App\Http\Resources\ConsultationResource;
use App\Http\Resources\DocumentResource;
use App\Models\Attachment;
use App\Models\Consultation;
use App\Models\ConsultationEvent;
use App\Models\ConsultationMessage;
use App\Models\ConsultationOffer;
use App\Models\ConsultationWaitRequest;
use App\Models\Invoice;
use App\Services\ConsultationService;
use App\Services\DocumentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConsultationController extends Controller
{
    public function __construct(
        private readonly ConsultationService $consultationService,
        private readonly DocumentService $documentService,
    ) {}

    public function createAppointment(CreateAppointmentRequest $request): JsonResponse
    {
        $consultation = $this->consultationService->createAppointment($request->user(), $request->validated());

        return ApiResponse::success(
            new ConsultationResource($consultation),
            'Appointment request created. Complete payment to confirm it.',
            [],
            201,
        );
    }

    public function createInstant(CreateInstantConsultationRequest $request): JsonResponse
    {
        $consultation = $this->consultationService->createInstant($request->user(), $request->validated());

        return ApiResponse::success(
            new ConsultationResource($consultation),
            data_get($consultation->metadata, 'free_chat')
                ? 'Free chat requested.'
                : 'Instant consultation request created. Complete payment to start matching.',
            [],
            201,
        );
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'view' => ['sometimes', 'in:orders,ongoing,history,pending'],
            'order_stage' => ['sometimes', 'in:in_review,waiting,delivered,closed'],
        ]);
        $consultations = $this->consultationService->listForUser(
            $request->user(),
            $filters['view'] ?? null,
            $filters['order_stage'] ?? null,
            customerOnly: $request->routeIs('website.data.chat.index'),
        );

        return ApiResponse::success(ConsultationResource::collection($consultations)->response()->getData(true));
    }

    public function show(Request $request, Consultation $consultation): JsonResponse
    {
        Gate::authorize('view', $consultation);

        $resource = new ConsultationResource($consultation->load([
            'customer',
            'lawyerProfile.user',
            'consultationType',
            'subcategory',
            'offers.lawyerProfile',
        ]));
        $details = $resource->resolve($request);
        if ($request->user()->id === $consultation->customer_id
            || $request->user()->id === $consultation->lawyerProfile?->user_id) {
            $details['order_answers'] = $consultation->orderAnswers();
        }

        return ApiResponse::success($details);
    }

    public function events(Request $request, Consultation $consultation): JsonResponse
    {
        Gate::authorize('view', $consultation);

        $events = ConsultationEvent::query()
            ->where('consultation_id', $consultation->id)
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success($events->toArray());
    }

    public function cancel(Request $request, Consultation $consultation, CancelConsultationRequest $formRequest): JsonResponse
    {
        if (! $request->user()->hasRole('admin')) {
            Gate::authorize('cancel', $consultation);
        }

        $consultation = $this->consultationService->cancel($request->user(), $consultation, $formRequest->validated());

        return ApiResponse::success(new ConsultationResource($consultation), 'Consultation cancelled.');
    }

    public function acceptOffer(
        Request $request,
        Consultation $consultation,
        ConsultationOffer $offer,
        RespondOfferRequest $formRequest,
    ): JsonResponse {
        return $this->respondOffer($request, $consultation, $offer, $formRequest, 'accept');
    }

    public function rejectOffer(
        Request $request,
        Consultation $consultation,
        ConsultationOffer $offer,
        RespondOfferRequest $formRequest,
    ): JsonResponse {
        return $this->respondOffer($request, $consultation, $offer, $formRequest, 'reject');
    }

    public function requestWait(
        Request $request,
        Consultation $consultation,
        ConsultationOffer $offer,
        RespondOfferRequest $formRequest,
    ): JsonResponse {
        return $this->respondOffer($request, $consultation, $offer, $formRequest, 'wait');
    }

    private function respondOffer(
        Request $request,
        Consultation $consultation,
        ConsultationOffer $offer,
        RespondOfferRequest $formRequest,
        string $decision,
    ): JsonResponse {
        $data = $formRequest->validated();
        $result = $this->consultationService->respondOffer(
            $request->user(),
            $consultation,
            $offer,
            $decision,
            isset($data['response_note']) ? (string) $data['response_note'] : null,
        );

        return ApiResponse::success([
            'consultation' => new ConsultationResource($result['consultation']),
            'offer' => new ConsultationOfferResource($result['offer']),
        ], 'Offer response recorded.');
    }

    public function waitDecision(
        Request $request,
        Consultation $consultation,
        WaitDecisionRequest $formRequest,
    ): JsonResponse {
        $consultation = $this->consultationService->waitDecision(
            $request->user(),
            $consultation,
            (string) $formRequest->validated('decision'),
        );

        return ApiResponse::success(new ConsultationResource($consultation), 'Wait decision recorded.');
    }

    public function offers(Request $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();

        $offers = ConsultationOffer::query()
            ->with([
                'consultation.customer',
                'consultation.subcategory',
                'consultation.consultationType',
            ])
            ->where('lawyer_profile_id', $profile->id)
            ->where('status', 'offered')
            ->whereHas('consultation', fn ($query) => $query->where('status', 'offer_sent'))
            ->where('expires_at', '>', now())
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(ConsultationOfferResource::collection($offers)->response()->getData(true));
    }

    public function changeAssignment(Request $request, Consultation $consultation): JsonResponse
    {
        $input = $request->validate([
            'action' => ['required', 'in:choose,automatic,retry'],
            'lawyer_id' => ['required_if:action,choose', 'integer', 'min:1'],
        ]);
        $this->consultationService->changeAssignment($request->user(), $consultation, $input);

        return $this->assignmentStatus($request, $consultation->fresh());
    }

    public function assignmentStatus(Request $request, Consultation $consultation): JsonResponse
    {
        if ($consultation->customer_id !== $request->user()->id && ! $request->user()->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden();
        }

        $canChange = $this->consultationService->canChangeAssignment($consultation);
        $selected = data_get($consultation->metadata, 'preferred_lawyer_profile_id');
        $profile = $selected ? \App\Models\LawyerProfile::with('presence')->find($selected) : null;
        $payment = in_array($consultation->status, ['assignment_failed', 'expired', 'cancelled', 'refunded'], true)
            ? $consultation->payments()->whereIn('status', ['captured', 'partially_refunded', 'refunded'])->latest('id')->first()
            : null;
        $refund = $payment ? \App\Models\Refund::query()->where('payment_id', $payment->id)->latest('id')->first() : null;
        $waitRequest = ConsultationWaitRequest::query()
            ->where('consultation_id', $consultation->id)
            ->latest('id')
            ->first();

        return ApiResponse::success([
            'consultation_public_id' => $consultation->public_id,
            'paid_minor' => $payment?->total_minor,
            'refund_status' => $refund?->status,
            'refund_minor' => $refund?->amount_minor,
            'selected_lawyer_name' => $profile?->display_name,
            'can_change' => $canChange,
            'declined' => $canChange && data_get($consultation->metadata, 'declined', false),
            'busy' => $canChange && $profile?->isOnline() && $profile->presence->current_load >= $profile->presence->max_concurrent,
            'alternatives' => $canChange && $request->boolean('alternatives')
                ? $this->consultationService->alternatives($consultation)
                    ->when($selected, fn ($q) => $q->where('id', '!=', $selected))
                    ->orderBy('display_name')->limit(50)->get(['id', 'display_name'])
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->display_name])
                : [],
            'status' => $consultation->status,
            'assignment_attempts' => $consultation->assignment_attempts,
            'callback_due_at' => data_get($consultation->metadata, 'callback_pending')
                ? data_get($consultation->metadata, 'callback_due_at')
                : null,
            'replacing_lawyer' => $consultation->lawyer_profile_id === null
                && data_get($consultation->metadata, 'callback_previous_lawyer') !== null,
            'latest_offer' => $consultation->offers()->latest('id')->first(),
            'wait_decision' => $waitRequest === null ? null : [
                'customer_decision' => $waitRequest->customer_decision,
                'decision_deadline_at' => $waitRequest->decision_deadline_at,
            ],
        ]);
    }

    public function start(Request $request, Consultation $consultation): JsonResponse
    {
        $consultation = $this->consultationService->start($consultation, $request->user());

        return ApiResponse::success(new ConsultationResource($consultation), 'Consultation started.');
    }

    public function end(Request $request, Consultation $consultation): JsonResponse
    {
        $consultation = $this->consultationService->end($consultation, $request->user());

        return ApiResponse::success(new ConsultationResource($consultation), 'Consultation completed.');
    }

    public function messages(Request $request, Consultation $consultation): JsonResponse
    {
        Gate::authorize('message', $consultation);

        $messages = $this->consultationService->messages($consultation);

        return ApiResponse::success(ConsultationMessageResource::collection($messages)->response()->getData(true));
    }

    public function sendMessage(
        Request $request,
        Consultation $consultation,
        SendMessageRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('message', $consultation);

        $data = $formRequest->validated();
        $data['client_temp_id'] = $request->validate([
            'client_temp_id' => ['sometimes', 'nullable', 'string', 'min:1', 'max:120'],
        ])['client_temp_id'] ?? null;

        $message = $this->consultationService->sendMessage($request->user(), $consultation, $data);

        return ApiResponse::success(new ConsultationMessageResource($message->load('attachment')), 'Message sent.', [], 201);
    }

    public function markMessageRead(
        Request $request,
        Consultation $consultation,
        ConsultationMessage $message,
    ): JsonResponse {
        Gate::authorize('message', $consultation);

        $message = $this->consultationService->markMessageRead($consultation, $message, $request->user());

        return ApiResponse::success(new ConsultationMessageResource($message), 'Message marked as read.');
    }

    public function storeAttachment(
        Request $request,
        Consultation $consultation,
        UploadDocumentRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('message', $consultation);

        $data = $formRequest->validated();
        if (in_array($consultation->status, ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'], true)) {
            throw ApiException::conflict('This discussion is closed.', 'CHAT_CLOSED');
        }
        if (data_get($consultation->metadata, 'custom_service_id') !== null
            && (int) $request->user()->id === (int) $consultation->customer_id
            && (! $consultation->clientCanUpload()
                || ($consultation->status === 'pending_payment' && ($data['purpose'] ?? null) !== 'document_support'))) {
            throw ApiException::validation('This service does not accept that document upload.');
        }
        $attachment = $this->documentService->upload(
            $request->user(),
            $formRequest->file('file'),
            (string) ($data['purpose'] ?? 'consultation'),
            [
                'attachable_type' => Consultation::class,
                'attachable_id' => $consultation->id,
            ],
        );
        $attachment->setAttribute('signedUrl', $this->documentService->signedUrl($attachment));

        return ApiResponse::success(new DocumentResource($attachment), 'Attachment uploaded.', [], 201);
    }

    public function showAttachment(Consultation $consultation, int $attachment): JsonResponse
    {
        Gate::authorize('view', $consultation);
        $file = Attachment::query()->where('attachable_type', Consultation::class)
            ->where('attachable_id', $consultation->id)->whereKey($attachment)->firstOrFail();
        abort_unless(
            $file->uploaded_by === auth()->id()
                || ($consultation->requiresAdminAssignment() && $file->purpose === 'document_support'
                    && $file->uploaded_by === $consultation->customer_id && $consultation->lawyerProfile?->user_id === auth()->id())
                || $consultation->messages()->where('attachment_id', $file->id)->exists(),
            404,
        );

        return ApiResponse::success(['url' => $this->documentService->signedUrl($file)]);
    }

    public function orderFiles(Consultation $consultation): JsonResponse
    {
        Gate::authorize('view', $consultation);
        $visible = $consultation->messages()->whereNotNull('attachment_id')->select('attachment_id');
        $files = Attachment::query()->where('attachable_type', Consultation::class)
            ->where('attachable_id', $consultation->id)
            ->where(fn ($query) => $query->where('uploaded_by', auth()->id())->orWhereIn('id', $visible)
                ->when($consultation->requiresAdminAssignment() && $consultation->lawyerProfile?->user_id === auth()->id(),
                    fn ($q) => $q->orWhere(fn ($file) => $file->where('uploaded_by',$consultation->customer_id)->where('purpose','document_support'))))
            ->latest('id')->get()->map->only(['id', 'purpose', 'original_file_name', 'created_at']);

        return ApiResponse::success($files);
    }

    public function orderAction(Request $request, Consultation $consultation): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:request_documents,deliver'],
            'message' => ['required', 'string', 'max:5000'],
            'attachment_id' => ['sometimes', 'integer', 'prohibited_if:action,request_documents'],
        ]);
        $order = $this->consultationService->updateServiceOrder($request->user(), $consultation, $data);

        return ApiResponse::success(new ConsultationResource($order));
    }

    public function notes(Request $request, Consultation $consultation): JsonResponse
    {
        Gate::authorize('view', $consultation);

        return ApiResponse::success($this->consultationService->notes($consultation, $request->user())->all());
    }

    public function addNote(
        Request $request,
        Consultation $consultation,
        CreateNoteRequest $formRequest,
    ): JsonResponse {
        $note = $this->consultationService->addNote($request->user(), $consultation, $formRequest->validated());

        return ApiResponse::success($note, 'Note added.', [], 201);
    }

    public function review(
        Request $request,
        Consultation $consultation,
        CreateReviewRequest $formRequest,
    ): JsonResponse {
        $review = $this->consultationService->review($request->user(), $consultation, $formRequest->validated());

        return ApiResponse::success($review, 'Review submitted for moderation.', [], 201);
    }

    public function invoice(Request $request, Consultation $consultation): JsonResponse
    {
        Gate::authorize('view', $consultation);

        $invoice = Invoice::query()
            ->where('consultation_id', $consultation->id)
            ->where('invoice_type', 'customer')
            ->latest('issued_at')
            ->firstOrFail();

        if ($invoice->subject_user_id !== $request->user()->id && ! $request->user()->hasAnyRole(['admin', 'finance'])) {
            throw ApiException::forbidden();
        }

        $attachment = $invoice->file_attachment_id === null
            ? null
            : Attachment::query()->findOrFail($invoice->file_attachment_id);

        return ApiResponse::success([
            'public_id' => $invoice->public_id,
            'amount_minor' => $invoice->amount_minor,
            'tax_minor' => $invoice->tax_minor,
            'currency' => $invoice->currency,
            'issued_at' => $invoice->issued_at,
            'download_url' => $attachment === null ? null : $this->documentService->signedUrl($attachment),
        ]);
    }
}
