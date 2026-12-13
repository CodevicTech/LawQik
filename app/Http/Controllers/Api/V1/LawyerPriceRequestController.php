<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreLawyerPriceRequest;
use App\Http\Resources\LawyerPriceRequestResource;
use App\Services\LawyerPriceApprovalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LawyerPriceRequestController extends Controller
{
    public function __construct(private readonly LawyerPriceApprovalService $priceRequests) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->priceRequests->pricingOverview($request->user()));
    }

    public function store(StoreLawyerPriceRequest $request): JsonResponse
    {
        $priceRequest = $this->priceRequests->request($request->user(), $request->validated());

        return ApiResponse::success(
            new LawyerPriceRequestResource($priceRequest),
            'Price change request submitted for admin approval.',
            status: 201,
        );
    }
}
