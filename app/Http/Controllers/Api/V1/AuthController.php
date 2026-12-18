<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterCustomerRequest;
use App\Http\Requests\Api\V1\RegisterLawyerRequest;
use App\Http\Requests\Api\V1\StoreDeviceTokenRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\AuthService;
use App\Services\PasswordRecoveryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function registerCustomer(RegisterCustomerRequest $request, AuthService $authService): JsonResponse
    {
        $result = $authService->registerCustomer($request->validated());

        return ApiResponse::success(
            ['user' => new UserResource($result['user']->load('roles')), 'token' => $result['token']],
            'Customer account created.',
            [],
            201,
        );
    }

    public function registerLawyer(RegisterLawyerRequest $request, AuthService $authService): JsonResponse
    {
        $result = $authService->registerLawyer($request->validated());

        return ApiResponse::success(
            ['user' => new UserResource($result['user']->load('roles')), 'token' => $result['token']],
            'Lawyer account created. Submit verification documents to go live.',
            [],
            201,
        );
    }

    public function login(LoginRequest $request, AuthService $authService): JsonResponse
    {
        $data = $request->validated();
        $result = $authService->login($data);

        $expected = $data['expected_account_type'] ?? null;
        if ($expected !== null && $result['user']->account_type !== $expected) {
            throw ApiException::forbidden('This account cannot sign in through this portal.');
        }

        return ApiResponse::success([
            'user' => new UserResource($result['user']->load('roles')),
            'token' => $result['token'],
            'token_type' => 'Bearer',
        ], 'Signed in.');
    }

    public function logout(Request $request, AuthService $authService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $authService->logout($user);

        return ApiResponse::success(null, 'Signed out.');
    }

    public function renew(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $abilities = $user->currentAccessToken()?->abilities ?? $user->roles()->pluck('name')->all();
        $user->currentAccessToken()?->delete();
        $token = $user->createToken('api', $abilities)->plainTextToken;

        return ApiResponse::success(['token' => $token, 'token_type' => 'Bearer'], 'Token renewed.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['roles', 'avatar', 'customerProfile', 'lawyerProfile']);

        return ApiResponse::success([
            'user' => new UserResource($user),
            'profile' => $user->customerProfile
                ? ['type' => 'customer', 'id' => $user->customerProfile->id]
                : ($user->lawyerProfile
                    ? ['type' => 'lawyer', 'id' => $user->lawyerProfile->id, 'verification_status' => $user->lawyerProfile->verification_status]
                    : null),
        ]);
    }

    public function updateMe(UpdateUserRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
            if ($user->hasRole('customer')) {
                return ApiResponse::error('VERIFY_EMAIL', 'Verify the new email address before saving.', [], 422);
            }
            $data['email_verified_at'] = null;
        }
        if (array_key_exists('phone_e164', $data) && $data['phone_e164'] !== $user->phone_e164) {
            $data['phone_verified_at'] = null;
        }

        $user->update($data);

        return ApiResponse::success(new UserResource($user->fresh()->load(['roles', 'avatar'])), 'Profile updated.');
    }

    public function forgotPassword(Request $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:254']]);

        return ApiResponse::success(['challenge' => $recovery->begin($data['identifier'])]);
    }

    public function verifyPasswordCodes(Request $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'uuid'],
            'email_code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'sms_code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        return ApiResponse::success(['reset_token' => $recovery->verify($data['challenge'], $data['email_code'], $data['sms_code'])]);
    }

    public function resetPassword(Request $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'uuid'],
            'reset_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);
        $recovery->reset($data['challenge'], $data['reset_token'], $data['password']);

        return ApiResponse::success(null, 'Password reset successfully.');
    }

    public function pushConfig(Request $request): JsonResponse
    {
        $appKey = $request->user()->hasRole('lawyer') ? 'lawyer_app' : 'customer_app';

        return ApiResponse::success([
            'projectId' => config('services.fcm.project'),
            'appId' => config('services.fcm.'.$appKey),
            'messagingSenderId' => config('services.fcm.sender'),
            'apiKey' => config('services.fcm.android_key'),
        ]);
    }

    public function storeDevice(StoreDeviceTokenRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $user->id,
                'platform' => $data['platform'],
                'provider' => $data['provider'] ?? 'fcm',
                'is_active' => true,
                'last_used_at' => now(),
            ],
        );

        return ApiResponse::success(['id' => $device->id], 'Device registered.', [], 201);
    }

    public function deleteDevice(Request $request, DeviceToken $deviceToken): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($deviceToken->user_id !== $user->id) {
            throw ApiException::forbidden();
        }

        $deviceToken->update(['is_active' => false]);

        return ApiResponse::success(null, 'Device revoked.');
    }
}
