<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateTicketRequest;
use App\Http\Requests\Api\V1\TicketMessageRequest;
use App\Http\Resources\TicketResource;
use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\Ticket;
use App\Services\SupportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SupportController extends Controller
{
    public function __construct(private readonly SupportService $supportService) {}

    public function storeTicket(CreateTicketRequest $request): JsonResponse
    {
        $ticket = $this->supportService->createTicket($request->user(), $request->validated());

        return ApiResponse::success(new TicketResource($ticket), 'Support ticket created.', [], 201);
    }

    public function tickets(Request $request): JsonResponse
    {
        $tickets = $this->supportService->tickets($request->user());

        return ApiResponse::success(TicketResource::collection($tickets)->response()->getData(true));
    }

    public function ticket(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);

        return ApiResponse::success(new TicketResource($ticket->load(['messages' => fn ($query) => $query->oldest('id')])));
    }

    public function reply(
        Request $request,
        Ticket $ticket,
        TicketMessageRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('message', $ticket);
        $message = $this->supportService->addMessage($request->user(), $ticket, $formRequest->validated());

        return ApiResponse::success($message, 'Reply added.', [], 201);
    }

    public function assign(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'assignee_id' => ['required', 'exists:users,id'],
        ]);

        $ticket = $this->supportService->assignTicket(
            $request->user(),
            $ticket,
            (int) $data['assignee_id'],
        );

        return ApiResponse::success(new TicketResource($ticket), 'Ticket assigned.');
    }

    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        $ticket = $this->supportService->closeTicket($request->user(), $ticket);

        return ApiResponse::success(new TicketResource($ticket), 'Ticket closed.');
    }

    public function openDispute(Request $request): JsonResponse
    {
        $data = $request->validate([
            'consultation_id' => ['required', 'exists:consultations,id'],
            'reason' => ['required', 'string'],
        ]);

        $consultation = Consultation::query()->findOrFail($data['consultation_id']);
        $dispute = $this->supportService->openDispute($request->user(), $consultation, (string) $data['reason']);

        return ApiResponse::success($this->serializeDispute($dispute), 'Dispute opened.', [], 201);
    }

    public function dispute(Request $request, Dispute $dispute): JsonResponse
    {
        $this->supportService->assertDisputeAccess($request->user(), $dispute);

        return ApiResponse::success($this->serializeDispute($dispute->load(['consultation', 'opener'])));
    }

    public function resolveDispute(Request $request, Dispute $dispute): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:resolve,reject'],
            'resolution' => ['sometimes', 'array'],
        ]);

        $dispute = $this->supportService->resolveDispute(
            $request->user(),
            $dispute,
            (string) $data['decision'],
            $data['resolution'] ?? [],
        );

        return ApiResponse::success($this->serializeDispute($dispute), 'Dispute resolved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDispute(Dispute $dispute): array
    {
        return [
            'public_id' => $dispute->public_id,
            'consultation_id' => $dispute->consultation_id,
            'opened_by' => $dispute->opened_by,
            'reason' => $dispute->reason,
            'status' => $dispute->status,
            'resolution' => $dispute->resolution,
            'resolved_at' => $dispute->resolved_at,
        ];
    }
}
