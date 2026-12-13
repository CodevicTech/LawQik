<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelWrittenAdviceRequest;
use App\Http\Requests\Api\V1\OpenWrittenAdviceDisputeRequest;
use App\Http\Requests\Api\V1\RespondWrittenAdviceRequest;
use App\Http\Requests\Api\V1\SendWrittenAdviceMessageRequest;
use App\Http\Requests\Api\V1\StoreWrittenAdviceOrderRequest;
use App\Http\Requests\Api\V1\UploadWrittenAdviceDeliverableRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ServiceFeeResource;
use App\Http\Resources\ServiceOrderResource;
use App\Http\Resources\WrittenAdviceMessageResource;
use App\Http\Resources\WrittenAdviceOrderResource;
use App\Models\WrittenAdviceOrder;
use App\Services\ServiceFeeService;
use App\Services\SupportService;
use App\Services\WrittenAdviceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WrittenAdviceOrderController extends Controller
{
    public function __construct(
        private readonly WrittenAdviceService $writtenAdviceService,
        private readonly ServiceFeeService $serviceFeeService,
        private readonly SupportService $supportService,
    ) {}

    public function fees(Request $request): JsonResponse
    {
        if ($request->filled('subcategory_id')) {
            return ApiResponse::success(
                $this->writtenAdviceService->quote((int) $request->query('subcategory_id')),
            );
        }

        return ApiResponse::success(
            ServiceFeeResource::collection($this->serviceFeeService->activeFees()),
        );
    }

    public function store(StoreWrittenAdviceOrderRequest $request): JsonResponse
    {
        $result = $this->writtenAdviceService->createOrder($request->user(), $request->validated());

        return ApiResponse::success([
            'written_advice_order' => new WrittenAdviceOrderResource($result['written_advice_order']),
            'service_order' => new ServiceOrderResource($result['service_order']),
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
        ], 'Written advice request created.', [], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->writtenAdviceService->listForUser($request->user());

        return ApiResponse::success(
            WrittenAdviceOrderResource::collection($orders)->response()->getData(true),
        );
    }

    public function show(Request $request, WrittenAdviceOrder $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return ApiResponse::success(
            new WrittenAdviceOrderResource(
                $order->load(['customer', 'lawyerProfile', 'subcategory', 'serviceOrder', 'messages']),
            ),
        );
    }

    public function accept(Request $request, WrittenAdviceOrder $order, RespondWrittenAdviceRequest $formRequest): JsonResponse
    {
        Gate::authorize('accept', $order);

        $order = $this->writtenAdviceService->accept(
            $request->user(),
            $order,
            $formRequest->validated('note'),
        );

        return ApiResponse::success(new WrittenAdviceOrderResource($order), 'Request accepted.');
    }

    public function reject(Request $request, WrittenAdviceOrder $order, RespondWrittenAdviceRequest $formRequest): JsonResponse
    {
        Gate::authorize('accept', $order);

        $order = $this->writtenAdviceService->reject(
            $request->user(),
            $order,
            (string) ($formRequest->validated('reason') ?? 'Not available'),
        );

        return ApiResponse::success(new WrittenAdviceOrderResource($order), 'Request declined.');
    }

    public function messages(Request $request, WrittenAdviceOrder $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return ApiResponse::success(
            WrittenAdviceMessageResource::collection($order->messages()->get()),
        );
    }

    public function sendMessage(
        Request $request,
        WrittenAdviceOrder $order,
        SendWrittenAdviceMessageRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('message', $order);

        $message = $this->writtenAdviceService->sendMessage(
            $request->user(),
            $order,
            $formRequest->validated(),
        );

        return ApiResponse::success(new WrittenAdviceMessageResource($message), 'Message sent.', [], 201);
    }

    public function uploadDeliverable(
        Request $request,
        WrittenAdviceOrder $order,
        UploadWrittenAdviceDeliverableRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('deliver', $order);

        $result = $this->writtenAdviceService->uploadDeliverable(
            $request->user(),
            $order,
            $formRequest->file('file'),
            $formRequest->safe()->only(['note']),
        );

        return ApiResponse::success([
            'written_advice_order' => new WrittenAdviceOrderResource($result['order']),
            'attachment' => new DocumentResource($result['attachment']),
        ], 'Deliverable uploaded.');
    }

    public function attachments(Request $request, WrittenAdviceOrder $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $attachments = array_map(function (array $item): DocumentResource {
            $item['attachment']->signedUrl = $item['signed_url'];

            return new DocumentResource($item['attachment']);
        }, $this->writtenAdviceService->attachments($order));

        return ApiResponse::success($attachments);
    }

    public function complete(Request $request, WrittenAdviceOrder $order): JsonResponse
    {
        Gate::authorize('complete', $order);

        $order = $this->writtenAdviceService->complete($request->user(), $order);

        return ApiResponse::success(new WrittenAdviceOrderResource($order), 'Request completed.');
    }

    public function cancel(
        Request $request,
        WrittenAdviceOrder $order,
        CancelWrittenAdviceRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('cancel', $order);

        $order = $this->writtenAdviceService->cancel(
            $request->user(),
            $order,
            (string) $formRequest->validated('reason'),
        );

        return ApiResponse::success(new WrittenAdviceOrderResource($order), 'Request cancelled.');
    }

    public function dispute(
        Request $request,
        WrittenAdviceOrder $order,
        OpenWrittenAdviceDisputeRequest $formRequest,
    ): JsonResponse {
        Gate::authorize('dispute', $order);

        $serviceOrder = $order->serviceOrder;

        abort_if($serviceOrder === null, 409, 'This request has no service order.');

        $dispute = $this->supportService->openDisputeForServiceOrder(
            $request->user(),
            $serviceOrder,
            (string) $formRequest->validated('reason'),
        );

        return ApiResponse::success([
            'dispute_public_id' => $dispute->public_id,
            'status' => $dispute->status,
        ], 'Dispute opened.', [], 201);
    }
}
