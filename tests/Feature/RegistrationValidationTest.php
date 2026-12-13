<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegistrationValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_duplicate_email_is_rejected_for_customer_registration(): void
    {
        $email = $this->uniqueEmail('duplicate');

        $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $email,
        ]))->assertCreated();

        $response = $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $email,
            'phone_e164' => $this->uniquePhone(),
        ]));

        $response->assertStatus(422);
        $this->assertValidationHasKey($response, 'email');
    }

    public function test_duplicate_phone_is_rejected_for_customer_registration(): void
    {
        $phone = $this->uniquePhone();

        $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $this->uniqueEmail('phone-a'),
            'phone_e164' => $phone,
        ]))->assertCreated();

        $response = $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $this->uniqueEmail('phone-b'),
            'phone_e164' => $phone,
        ]));

        $response->assertStatus(422);
        $this->assertValidationHasKey($response, 'phone_e164');
    }

    public function test_phone_login_works(): void
    {
        $phone = $this->uniquePhone();
        $password = 'password123';

        $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $this->uniqueEmail('phone-login'),
            'phone_e164' => $phone,
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'phone_e164' => $phone,
            'password' => $password,
            'expected_account_type' => 'customer',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.phone_e164', $phone)
            ->assertJsonPath('data.user.account_type', 'customer');
    }

    public function test_expected_account_type_mismatch_is_rejected(): void
    {
        $email = $this->uniqueEmail('mismatch');
        $password = 'password123';

        $this->postJson('/api/v1/auth/register/customer', $this->customerPayload([
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
            'expected_account_type' => 'lawyer',
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_lawyer_registration_missing_required_profile_fields_is_rejected(): void
    {
        $base = [
            'name' => 'Missing Fields Lawyer',
            'email' => $this->uniqueEmail('lawyer-missing'),
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $response = $this->postJson('/api/v1/auth/register/lawyer', $base);
        $response->assertStatus(422);
        $this->assertValidationHasKey($response, 'display_name');

        $missingName = $base;
        $missingName['display_name'] = 'Missing Name Lawyer';
        unset($missingName['name']);

        $response = $this->postJson('/api/v1/auth/register/lawyer', $missingName);
        $response->assertStatus(422);
        $this->assertValidationHasKey($response, 'name');

        $missingPassword = $base;
        $missingPassword['display_name'] = 'Missing Password Lawyer';
        unset($missingPassword['password'], $missingPassword['password_confirmation']);

        $response = $this->postJson('/api/v1/auth/register/lawyer', $missingPassword);
        $response->assertStatus(422);
        $this->assertValidationHasKey($response, 'password');
    }

    public function test_otp_resend_rate_limit_and_duplicate_verify_are_handled(): void
    {
        $email = $this->uniqueEmail('otp');
        $user = $this->userWithRoles(['customer'], ['email' => $email]);

        $this->clearOtpRateLimit($email);

        $sent = $this->postJson('/api/v1/auth/otp/send', [
            'destination' => $email,
            'channel' => 'email',
            'purpose' => 'verification',
        ])->assertOk()->assertJsonPath('success', true);

        $code = (string) $sent->json('data.code');
        $this->assertNotSame('', $code);

        $resend = $this->postJson('/api/v1/auth/otp/send', [
            'destination' => $email,
            'channel' => 'email',
            'purpose' => 'verification',
        ]);
        $this->assertContains($resend->status(), [409, 429]);

        $this->clearOtpRateLimit($email);

        $verified = $this->postJson('/api/v1/auth/otp/verify', [
            'destination' => $email,
            'code' => $code,
            'purpose' => 'verification',
        ])->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame($user->email, $verified->json('data.email'));

        $duplicate = $this->postJson('/api/v1/auth/otp/verify', [
            'destination' => $email,
            'code' => $code,
            'purpose' => 'verification',
        ]);
        $this->assertContains($duplicate->status(), [400, 422, 429]);
        if ($duplicate->status() === 400) {
            $duplicate->assertJsonPath('error.code', 'OTP_INVALID');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function customerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Customer',
            'email' => $this->uniqueEmail('customer'),
            'phone_e164' => $this->uniquePhone(),
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'preferred_language' => 'en',
        ], $overrides);
    }

    private function uniqueEmail(string $prefix): string
    {
        return $prefix.'-'.Str::lower(Str::random(12)).'@example.test';
    }

    private function uniquePhone(): string
    {
        return '+1555'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }

    private function clearOtpRateLimit(string $destination): void
    {
        foreach ([$destination, '127.0.0.1', $destination.'|127.0.0.1'] as $key) {
            RateLimiter::clear('otp|'.$key);
            RateLimiter::clear($key);
        }
        RateLimiter::clear('otp|'.$destination.'|127.0.0.1');
    }

    private function assertValidationHasKey($response, string $key): void
    {
        $json = $response->json();
        $errors = $json['errors'] ?? $json['error']['details'] ?? $json['error']['errors'] ?? null;
        $this->assertIsArray($errors, 'Expected validation errors array.');
        $this->assertArrayHasKey($key, $errors);
    }
}
