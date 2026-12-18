<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendOtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_customer_can_register_and_read_own_profile(): void
    {
        $response = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Test Customer',
            'username' => 'Test.Customer',
            'phone_e164' => '+919876543211',
            'email' => 'customer@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'preferred_language' => 'en',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.username', 'test.customer')
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.account_type', 'customer')
            ->assertJsonPath('data.user.roles.0', 'customer');

        $token = $response->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'customer@example.test');
    }

    public function test_username_email_and_indian_mobile_can_all_sign_in(): void
    {
        $user = $this->userWithRoles(['customer'], [
            'username' => 'lawqik_client', 'email' => 'login-identifiers@example.test',
            'phone_e164' => '+919876543212', 'password' => 'ExamplePass123',
        ]);
        foreach (['LawQik_Client', 'LOGIN-IDENTIFIERS@example.test', '9876543212'] as $identifier) {
            $this->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => 'ExamplePass123'])
                ->assertOk()->assertJsonPath('data.user.public_id', $user->public_id);
        }
    }

    public function test_lawyer_registration_creates_draft_profile(): void
    {
        $response = $this->postJson('/api/v1/auth/register/lawyer', [
            'name' => 'Advocate One',
            'display_name' => 'Advocate One',
            'email' => 'lawyer@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.account_type', 'lawyer');

        $this->assertDatabaseHas('lawyer_profiles', [
            'user_id' => User::query()->where('email', 'lawyer@example.test')->value('id'),
            'verification_status' => 'draft',
        ]);
    }

    public function test_login_rejects_wrong_portal_account_type(): void
    {
        $user = $this->userWithRoles(['customer'], ['email' => 'portal@example.test']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'expected_account_type' => 'lawyer',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_otp_can_be_sent_and_verified(): void
    {
        $user = $this->userWithRoles(['customer'], ['email' => 'otp@example.test']);

        $sent = $this->postJson('/api/v1/auth/otp/send', [
            'destination' => $user->email,
            'channel' => 'email',
            'purpose' => 'verification',
        ]);

        $sent->assertOk()->assertJsonPath('success', true);

        $this->postJson('/api/v1/auth/otp/verify', [
            'destination' => $user->email,
            'code' => $sent->json('data.code'),
            'purpose' => 'verification',
        ])->assertOk()->assertJsonPath('data.email', $user->email);
    }

    public function test_password_reset_requires_codes_from_both_channels(): void
    {
        $user = $this->userWithRoles(['customer'], ['email' => 'reset@example.test']);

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
        $this->postJson('/api/v1/auth/password/verify', [...$verification, 'sms_code' => $verification['email_code']])
            ->assertUnprocessable();
        $resetToken = $this->postJson('/api/v1/auth/password/verify', $verification)
            ->assertOk()->json('data.reset_token');

        $this->postJson('/api/v1/auth/password/reset', [
            'challenge' => $challenge,
            'reset_token' => $resetToken,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'newpassword123',
            'expected_account_type' => 'customer',
        ])->assertOk()->assertJsonPath('data.user.email', $user->email);
    }

    public function test_role_middleware_blocks_customer_from_lawyer_endpoints(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $admin = $this->userWithRoles(['admin']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/lawyer/dashboard')
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = $this->userWithRoles(['customer']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'token' => hash('sha256', $token),
        ]);
    }
}
