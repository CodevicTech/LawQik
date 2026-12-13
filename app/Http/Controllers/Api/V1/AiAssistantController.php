<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateAiConversationRequest;
use App\Http\Requests\Api\V1\SendAiMessageRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Services\AiAssistantService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AI Lawyer is a separate product. It has no consultation, assignment or
 * private-channel endpoints and never labels AI output as advocate-approved.
 */
class AiAssistantController extends Controller
{
    public function __construct(private readonly AiAssistantService $aiAssistantService) {}

    public function sources(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'sources' => $this->aiAssistantService->sources((string) $request->query('language', 'en')),
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $conversations = $this->aiAssistantService->conversations($request->user());

        return ApiResponse::success(
            AiConversationResource::collection($conversations)->response()->getData(true),
        );
    }

    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $conversation = $this->aiAssistantService->show($request->user(), $conversation);

        return ApiResponse::success([
            'conversation' => new AiConversationResource($conversation),
            'messages' => AiMessageResource::collection($conversation->messages),
        ]);
    }

    public function start(CreateAiConversationRequest $request): JsonResponse
    {
        $result = $this->aiAssistantService->start(
            $request->user(),
            (string) $request->validated('language', 'en'),
            (string) $request->validated('question'),
            $request->header('Idempotency-Key'),
        );

        return ApiResponse::success($this->formatAnswer($result), 'AI answer generated.', [], 201);
    }

    public function reply(SendAiMessageRequest $request, AiConversation $conversation): JsonResponse
    {
        $result = $this->aiAssistantService->reply(
            $request->user(),
            $conversation,
            (string) $request->validated('question'),
            $request->header('Idempotency-Key'),
        );

        return ApiResponse::success($this->formatAnswer($result), 'AI answer generated.');
    }

    public function close(Request $request, AiConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== $request->user()->id) {
            throw ApiException::forbidden('This conversation does not belong to you.');
        }

        $conversation->update(['status' => AiConversation::STATUS_CLOSED]);

        return ApiResponse::success(new AiConversationResource($conversation->fresh()), 'Conversation closed.');
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function formatAnswer(array $result): array
    {
        return [
            'conversation' => new AiConversationResource($result['conversation']),
            'message' => new AiMessageResource($result['message']),
            'sources' => $result['sources'],
            'credits_debited' => $result['credits_debited'],
            'free_question' => $result['free_question'],
            'disclaimer' => $result['disclaimer'],
        ];
    }
}
