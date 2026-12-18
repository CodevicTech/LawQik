<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendOtpCode;
use App\Models\Consultation;
use App\Models\ExpertiseSubcategory;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class TokenLifecycleSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_token_renew_returns_new_token_and_old_token_is_rejected(): void
    {
        $user = $this->userWithRoles(['customer'], ['email' => $this->uniqueEmail('renew')]);
        $oldToken = $user->createToken('api', ['customer'])->plainTextToken;

        $response = $this->withToken($oldToken)
            ->postJson('/api/v1/auth/token/renew')
            ->assertOk()
            ->assertJsonPath('success', true);

        $newToken = (string) $response->json('data.token');
        $this->assertNotSame('', $newToken);
        $this->assertNotSame($oldToken, $newToken);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($oldToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($newToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = $this->userWithRoles(['customer'], ['email' => $this->uniqueEmail('logout')]);
        $token = $user->createToken('api', ['customer'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'token' => hash('sha256', explode('|', $token, 2)[1] ?? $token),
        ]);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_malformed_and_garbage_bearer_tokens_are_rejected_on_protected_api_groups(): void
    {
        $garbageTokens = [
            'not-a-real-token',
            'Bearer garbage',
            '1|garbage',
            base64_encode('garbage'),
        ];

        $protectedEndpoints = [
            ['GET', '/api/v1/auth/me'],
            ['GET', '/api/v1/consultations'],
            ['GET', '/api/v1/lawyer/dashboard'],
            ['GET', '/api/v1/admin/dashboard'],
            ['GET', '/api/v1/wallet'],
            ['GET', '/api/v1/notifications'],
        ];

        foreach ($garbageTokens as $garbageToken) {
            foreach ($protectedEndpoints as [$method, $uri]) {
                auth()->forgetGuards();
                $this->flushHeaders();

                $this->withHeader('Authorization', 'Bearer '.$garbageToken)
                    ->json($method, $uri)
                    ->assertUnauthorized();
            }
        }
    }

    public function test_password_reset_invalidates_existing_tokens(): void
    {
        $email = $this->uniqueEmail('reset');
        $user = $this->userWithRoles(['customer'], ['email' => $email]);
        $token = $user->createToken('api', ['customer'])->plainTextToken;

        $this->clearOtpRateLimit($email);

        $user->update(['phone_e164' => '+919876543210', 'username' => 'reset_user']);
        Bus::fake([SendOtpCode::class]);
        $challenge = $this->postJson('/api/v1/auth/password/forgot', [
            'identifier' => 'reset_user',
        ])->assertOk()->json('data.challenge');
        $codes = Bus::dispatched(SendOtpCode::class)->keyBy('channel');
        $this->assertCount(2, $codes);
        $verification = [
            'challenge' => $challenge,
            'email_code' => $codes['email']->code,
            'sms_code' => $codes['sms']->code,
        ];
        $resetToken = $this->postJson('/api/v1/auth/password/verify', $verification)
            ->assertOk()->json('data.reset_token');

        $this->postJson('/api/v1/auth/password/reset', [
            'challenge' => $challenge,
            'reset_token' => $resetToken,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk()->assertJsonPath('success', true);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
            'token' => hash('sha256', explode('|', $token, 2)[1] ?? $token),
        ]);

        auth()->forgetGuards();
        $this->flushHeaders();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'new-password-123',
            'expected_account_type' => 'customer',
        ])->assertOk()->assertJsonPath('data.user.email', $email);

        $freshToken = (string) $login->json('data.token');
        $this->assertNotSame('', $freshToken);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($freshToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $email);
    }

    public function test_blocked_user_cannot_access_protected_actions_and_unblocking_restores_access(): void
    {
        $admin = $this->userWithRoles(['admin'], ['email' => $this->uniqueEmail('admin')]);
        $customer = $this->userWithRoles(['customer'], ['email' => $this->uniqueEmail('blocked-customer')]);
        $lawyerUser = $this->userWithRoles(['lawyer'], ['email' => $this->uniqueEmail('blocked-lawyer')]);
        $profile = $this->lawyerProfile($lawyerUser);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $consultation = $this->createPaidAcceptedConsultation($customer, $profile, $subcategory);
        $customerToken = $customer->createToken('api', ['customer'])->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users/'.$customer->public_id.'/status', ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        auth()->forgetGuards();
        $this->flushHeaders();

        $blocked = $this->withToken($customerToken)
            ->getJson('/api/v1/lawyers/search');
        $this->assertContains($blocked->status(), [401, 403]);
        $blockedStatus = $blocked->status();
        if ($blockedStatus === 403) {
            $blocked->assertJsonPath('error.code', 'ACCOUNT_BLOCKED');
        }

        $this->assertBlockedAction($customer, $blockedStatus, 'POST', '/api/v1/consultations/appointments', [
            'lawyer_profile_id' => $profile->id,
            'consultation_type_code' => 'video',
            'subcategory_id' => $subcategory->id,
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ], $this->idempotencyHeader());

        $this->assertBlockedAction($customer, $blockedStatus, 'POST', '/api/v1/consultations/'.$consultation->public_id.'/messages', [
            'body' => 'Blocked message',
        ]);

        $this->assertBlockedAction($customer, $blockedStatus, 'POST', '/api/v1/consultations/'.$consultation->public_id.'/call/invite', [], $this->idempotencyHeader());

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users/'.$customer->public_id.'/status', ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $freshToken = $customer->fresh()->createToken('api', ['customer'])->plainTextToken;

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($freshToken)
            ->getJson('/api/v1/lawyers/search')
            ->assertOk()
            ->assertJsonPath('success', true);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($freshToken)
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Unblocked message',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($freshToken)
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/invite')
            ->assertCreated()
            ->assertJsonPath('success', true);

        auth()->forgetGuards();
        $this->flushHeaders();

        $this->withToken($freshToken)
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDays(2)->setTime(10, 0)->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function assertBlockedAction(User $user, int $expectedStatus, string $method, string $uri, array $payload = [], array $headers = []): void
    {
        $token = $user->fresh()->createToken('api-blocked-'.Str::random(6), ['customer'])->plainTextToken;
        auth()->forgetGuards();
        $this->flushHeaders();

        $request = $this->withToken($token);
        if ($headers !== []) {
            $request = $request->withHeaders($headers);
        }

        $request->json($method, $uri, $payload)->assertStatus($expectedStatus);
    }

    private function createPaidAcceptedConsultation(User $customer, $profile, ExpertiseSubcategory $subcategory): Consultation
    {
        config(['payment.default_gateway' => 'manual']);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->setTime(9, 0)->toIso8601String(),
            ])
            ->assertCreated();

        $consultation = Consultation::query()
            ->where('public_id', $response->json('data.public_id'))
            ->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_'.Str::lower(Str::random(12)),
            ])
            ->assertOk();

        return $consultation->fresh();
    }

    private function uniqueEmail(string $prefix): string
    {
        return $prefix.'-'.Str::lower(Str::random(12)).'@example.test';
    }

    private function clearOtpRateLimit(string $destination): void
    {
        RateLimiter::clear('otp|'.$destination.'|127.0.0.1');
    }
}
