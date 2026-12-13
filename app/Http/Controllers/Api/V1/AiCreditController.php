<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateAiCreditPurchaseRequest;
use App\Http\Resources\AiCreditPackageResource;
use App\Http\Resources\CreditTransactionResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ServiceOrderResource;
use App\Models\AiCreditPackage;
use App\Services\AiCreditService;
use App\Services\CreditService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AI Lawyer is a separate product. These endpoints never create consultations,
 * assign lawyers, or expose advocate channels.
 */
class AiCreditController extends Controller
{
    public function __construct(
        private readonly AiCreditService $aiCreditService,
        private readonly CreditService $creditService,
    ) {}

    public function packages(): JsonResponse
    {
        $packages = AiCreditPackage::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(AiCreditPackageResource::collection($packages));
    }

    public function balance(Request $request): JsonResponse
    {
        $customer = $request->user();

        return ApiResponse::success([
            'balance' => $this->creditService->balance($customer),
            'free_questions_remaining' => $this->creditService->freeRemaining($customer),
            'non_withdrawable' => true,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $transactions = $this->creditService->history($request->user());

        return ApiResponse::success(
            CreditTransactionResource::collection($transactions)->response()->getData(true),
        );
    }

    public function purchase(CreateAiCreditPurchaseRequest $request): JsonResponse
    {
        $result = $this->aiCreditService->purchase(
            $request->user(),
            $request->validated('package_code'),
            $request->validated('coupon_code'),
        );

        return ApiResponse::success([
            'service_order' => new ServiceOrderResource($result['order']),
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
            'credits' => (int) data_get($result['order']->price_snapshot ?? [], 'ai_credit_package.credits', 0),
        ], 'AI credit package ready for payment.', [], 201);
    }
}
