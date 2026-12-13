<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateCustomerProfileRequest;
use App\Http\Resources\CustomerProfileResource;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profileService) {}

    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->customerProfile()->firstOrFail();

        return ApiResponse::success(new CustomerProfileResource($profile->load('user.avatar')));
    }

    public function update(UpdateCustomerProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->updateCustomer($request->user(), $request->validated());

        return ApiResponse::success(new CustomerProfileResource($profile->load('user.avatar')), 'Customer profile updated.');
    }
}
