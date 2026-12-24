<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateWithdrawalRequest;
use App\Http\Requests\Api\V1\StorePayoutAccountRequest;
use App\Http\Resources\PayoutAccountResource;
use App\Http\Resources\WithdrawalRequestResource;
use App\Models\PayoutAccount;
use App\Models\WithdrawalRequest;
use App\Services\PayoutService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayoutController extends Controller
{
    public function __construct(private readonly PayoutService $payoutService) {}

    public function wallet(Request $request): JsonResponse
    {
        $wallet = $this->payoutService->wallet($request->user());

        return ApiResponse::success([
            'currency' => $wallet->currency,
            'available_minor' => $wallet->available_minor,
            'pending_minor' => $wallet->pending_minor,
            'lifetime_earned_minor' => $wallet->lifetime_earned_minor,
            'earnings' => $this->payoutService->earningsBreakdown($request->user()),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        return ApiResponse::success($this->payoutService->transactions($request->user())->all());
    }

    public function accounts(Request $request): JsonResponse
    {
        return ApiResponse::success(
            PayoutAccountResource::collection($this->payoutService->accounts($request->user())),
        );
    }

    public function storeAccount(StorePayoutAccountRequest $request): JsonResponse
    {
        $account = $this->payoutService->createAccount($request->user(), $request->validated());

        return ApiResponse::success(new PayoutAccountResource($account), 'Payout account submitted for admin approval.', [], 201);
    }

    public function updateAccount(
        Request $request,
        PayoutAccount $account,
        StorePayoutAccountRequest $formRequest,
    ): JsonResponse {
        $account = $this->payoutService->updateAccount($request->user(), $account, $formRequest->validated());

        return ApiResponse::success(new PayoutAccountResource($account), 'Payout change submitted for admin approval.');
    }

    public function destroyAccount(Request $request, PayoutAccount $account): JsonResponse
    {
        $this->payoutService->deleteAccount($request->user(), $account);

        return ApiResponse::success(null, 'Payout account removed.');
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $withdrawals = WithdrawalRequest::query()
            ->when(! $request->user()->hasAnyRole(['admin', 'finance']), fn ($query) => $query
                ->where('lawyer_profile_id', $request->user()->lawyerProfile?->id ?? -1))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(
            WithdrawalRequestResource::collection($withdrawals)->response()->getData(true),
        );
    }

    public function withdrawal(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        if ($withdrawal->lawyer_profile_id !== $request->user()->lawyerProfile?->id
            && ! $request->user()->hasAnyRole(['admin', 'finance'])) {
            abort(404);
        }

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal));
    }

    public function requestWithdrawal(CreateWithdrawalRequest $request): JsonResponse
    {
        $withdrawal = $this->payoutService->requestWithdrawal($request->user(), $request->validated());

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal), 'Withdrawal requested.', [], 201);
    }

    public function cancelWithdrawal(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $withdrawal = $this->payoutService->cancelWithdrawal($request->user(), $withdrawal);

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal), 'Withdrawal cancelled.');
    }

    public function failWithdrawal(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $withdrawal = $this->payoutService->failWithdrawal($request->user(), $withdrawal, $data['reason']);

        return ApiResponse::success(new WithdrawalRequestResource($withdrawal), 'Withdrawal marked as failed.');
    }
}
