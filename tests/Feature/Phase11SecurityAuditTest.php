<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase11SecurityAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_customer_can_register_login_and_read_only_their_own_profile(): void
    {
        $email = 'customer-'.Str::lower(Str::random(10)).'@example.com';
        $payload = [
            'name' => 'QA Customer',
            'email' => $email,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ];

        $registered = $this->postJson('/api/v1/auth/register/customer', $payload)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.account_type', 'customer');

        $token = (string) $registered->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $email)
            ->assertJsonPath('data.profile.type', 'customer');

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'StrongPass123!',
        ])->assertOk()->assertJsonPath('data.user.email', $email);
    }

    public function test_login_rejects_wrong_password_and_wrong_portal_type(): void
    {
        $customer = $this->userWithRoles(['customer'], [
            'email' => 'qa-'.Str::lower(Str::random(10)).'@example.com',
            'password' => 'StrongPass123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'WrongPassword123!',
        ])->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'StrongPass123!',
            'expected_account_type' => 'lawyer',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_protected_routes_reject_missing_and_revoked_tokens(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $customer = $this->userWithRoles(['customer']);
        $token = $customer->createToken('qa')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        auth()->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_customer_cannot_reach_lawyer_only_routes(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/lawyer/profile')
            ->assertForbidden();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertForbidden();
    }

    public function test_blocked_account_is_cut_off_even_with_an_existing_token(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $admin = $this->userWithRoles(['admin']);
        $token = $customer->createToken('qa')->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users/'.$customer->public_id.'/status', ['status' => 'banned'])
            ->assertOk()
            ->assertJsonPath('data.status', 'banned');

        auth()->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_BLOCKED');

        $this->flushHeaders();
        auth()->forgetGuards();

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_admin_status_change_writes_an_audit_log(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $admin = $this->userWithRoles(['admin']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users/'.$customer->public_id.'/status', ['status' => 'suspended'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'user.status',
            'subject_type' => User::class,
            'subject_id' => $customer->id,
        ]);
    }

    public function test_user_cannot_read_or_mark_another_users_notification(): void
    {
        $owner = $this->userWithRoles(['customer']);
        $other = $this->userWithRoles(['customer']);

        $notification = Notification::query()->create([
            'user_id' => $owner->id,
            'channel' => 'in_app',
            'event_type' => 'payment.captured',
            'title' => 'Payment captured',
            'body' => 'Your payment was captured.',
            'status' => 'queued',
        ]);

        $this->actingAs($other, 'sanctum')
            ->postJson('/api/v1/notifications/'.$notification->id.'/read')
            ->assertForbidden();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'status' => 'queued',
            'read_at' => null,
        ]);
    }

    public function test_sql_injection_payloads_in_search_are_treated_as_literal_text(): void
    {
        $this->getJson('/api/v1/lawyers/search?search='.urlencode("' OR 1=1 --"))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/lawyers/search?sort='.urlencode('rating; DROP TABLE users;--'))
            ->assertUnprocessable();

        $this->assertDatabaseCount('users', User::query()->count());
    }

    public function test_auth_endpoint_enforces_rate_limiting(): void
    {
        $email = 'rate-'.Str::lower(Str::random(10)).'@example.com';

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $response = $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => 'WrongPassword123!',
            ]);

            if ($attempt === 5) {
                $response->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
            }
        }

        RateLimiter::clear('auth|'.$email.'|127.0.0.1');
    }

    public function test_lawyer_document_upload_rejects_executable_files(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->post('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->create('malware.php', 10, 'application/x-php'),
                'purpose' => 'identity_proof',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertDatabaseCount('lawyer_verification_documents', 0);
    }
}
