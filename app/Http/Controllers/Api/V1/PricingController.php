<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\QuoteRequest;
use App\Http\Resources\PriceQuoteResource;
use App\Services\PricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PricingController extends Controller
{
    public function quote(QuoteRequest $request, PricingService $pricingService): JsonResponse
    {
        $data = $request->validated();

        $quote = $pricingService->quote(
            $request->user(),
            (string) $data['consultation_type_code'],
            (int) $data['subcategory_id'],
            isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            isset($data['lawyer_profile_id']) ? (int) $data['lawyer_profile_id'] : null,
            instant: ! isset($data['lawyer_profile_id']) && $request->boolean('instant'),
        );

        return ApiResponse::success(new PriceQuoteResource($quote), 'Price quote calculated.');
    }
}
