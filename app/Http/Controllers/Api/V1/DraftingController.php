<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateDraftingOrderRequest;
use App\Http\Requests\Api\V1\SubmitDraftVersionRequest;
use App\Http\Resources\DraftingOrderResource;
use App\Http\Resources\DraftingVersionResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ServiceFeeResource;
use App\Http\Resources\ServiceOrderResource;
use App\Models\DraftingOrder;
use App\Models\DraftingVersion;
use App\Services\DraftingService;
use App\Services\ServiceFeeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DraftingController extends Controller
{
    public function __construct(private readonly DraftingService $drafting) {}

    public function types(ServiceFeeService $fees): JsonResponse
    {
        $fee = $fees->activeFee('drafting');

        return ApiResponse::success(['types' => DraftingService::DRAFT_TYPES, 'fee' => $fee ? new ServiceFeeResource($fee) : null]);
    }

    public function store(CreateDraftingOrderRequest $request): JsonResponse
    {
        $result = $this->drafting->createOrder($request->user(), $request->validated('draft_type'), $request->validated('language', 'en'), $request->validated('inputs', []), $request->validated('coupon_code'));

        return ApiResponse::success([
            'drafting_order' => new DraftingOrderResource($result['order']),
            'service_order' => new ServiceOrderResource($result['order']->serviceOrder),
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
        ], 'Drafting order created.', [], 201);
    }

    public function customerOrders(Request $request): JsonResponse
    {
        return ApiResponse::success(DraftingOrderResource::collection($this->drafting->listForUser($request->user()))->response()->getData(true));
    }

    public function lawyerQueue(Request $request): JsonResponse
    {
        return ApiResponse::success(DraftingOrderResource::collection($this->drafting->listForLawyer($request->user()))->response()->getData(true));
    }

    public function show(Request $request, DraftingOrder $order): JsonResponse
    {
        return ApiResponse::success(new DraftingOrderResource($this->drafting->show($request->user(), $order)));
    }

    public function versions(Request $request, DraftingOrder $order): JsonResponse
    {
        return ApiResponse::success(DraftingVersionResource::collection($this->drafting->show($request->user(), $order)->versions));
    }

    public function submitVersion(SubmitDraftVersionRequest $request, DraftingOrder $order): JsonResponse
    {
        $version = $this->drafting->submitLawyerVersion($order, $request->user(), $request->validated('content'), $request->boolean('approve'));

        return ApiResponse::success(new DraftingVersionResource($version), 'Draft saved.', [], 201);
    }

    public function approve(Request $request, DraftingOrder $order, DraftingVersion $version): JsonResponse
    {
        abort_unless($order->versions()->whereKey($version->id)->exists(), 404);

        return ApiResponse::success(new DraftingVersionResource($this->drafting->approveVersion($order, $version, $request->user())));
    }

    public function deliver(Request $request, DraftingOrder $order): JsonResponse
    {
        return ApiResponse::success(new DraftingOrderResource($this->drafting->deliver($order, $request->user())));
    }

    public function deliverable(Request $request, DraftingOrder $order): JsonResponse
    {
        $result = $this->drafting->deliverable($order, $request->user());

        return ApiResponse::success(['content' => $result['content'], 'version' => new DraftingVersionResource($result['version'])]);
    }

    public function signedDeliverable(Request $request, DraftingOrder $order): JsonResponse
    {
        return ApiResponse::success(['url' => $this->drafting->signedDeliverableUrl($order, $request->user())]);
    }

    public function deliverableDownload(DraftingOrder $order): StreamedResponse
    {
        $content = $this->drafting->deliverable($order, $order->user)['content'];

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, 'draft-'.$order->public_id.'.txt', ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function cancel(Request $request, DraftingOrder $order): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return ApiResponse::success(new DraftingOrderResource($this->drafting->cancel($request->user(), $order, $data['reason'])));
    }
}
