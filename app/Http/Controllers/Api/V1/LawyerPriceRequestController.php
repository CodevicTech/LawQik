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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            'Direct booking price saved.',
            status: 201,
        );
    }

    public function storeBatch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array', 'list', 'min:1', 'max:9'],
            'prices.*' => ['required', 'array:consultation_type_code,duration_minutes,requested_amount_minor'],
            'prices.*.consultation_type_code' => ['required', 'in:chat,voice,video'],
            'prices.*.duration_minutes' => ['required', 'integer', 'in:15,30,45'],
            'prices.*.requested_amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $seen = [];
        foreach ($data['prices'] as $price) {
            $key = $price['consultation_type_code'].':'.$price['duration_minutes'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['prices' => 'Enter only one price per consultation type and duration.']);
            }
            $seen[$key] = true;
        }

        DB::transaction(function () use ($request, $data): void {
            foreach ($data['prices'] as $price) {
                $this->priceRequests->request($request->user(), $price + ['notes' => $data['notes'] ?? null]);
            }
        });

        return ApiResponse::success($this->priceRequests->pricingOverview($request->user()), 'Direct booking prices saved.');
    }
}
