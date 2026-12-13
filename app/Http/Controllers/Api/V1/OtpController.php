<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SendOtpRequest;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Services\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class OtpController extends Controller
{
    public function send(SendOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $data = $otpService->send(
            (string) $request->validated('destination'),
            (string) $request->validated('channel'),
            (string) $request->validated('purpose', 'verification'),
        );

        return ApiResponse::success([
            'destination' => $data['destination'],
            'channel' => $data['channel'],
            'expires_in' => $data['expires_in'],
            'code' => $data['code'],
        ], 'OTP sent.');
    }

    public function verify(VerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $user = $otpService->verify(
            (string) $request->validated('destination'),
            (string) $request->validated('code'),
            (string) $request->validated('purpose', 'verification'),
        );

        return ApiResponse::success(new UserResource($user->load('roles')), 'OTP verified.');
    }
}
