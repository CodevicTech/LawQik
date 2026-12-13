<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationReview;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\User;
use Tests\TestCase;

class AdminModerationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_admin_can_review_verifications_and_manage_user_accounts(): void
    {
        $admin = $this->userWithRoles(['admin']);
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer, [
            'verification_status' => 'submitted',
            'is_active' => false,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.users', 3)
            ->assertJsonPath('data.lawyers', 1)
            ->assertJsonPath('data.pending_verifications', 1);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/verifications?status=submitted')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.id', $profile->id);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/verifications/'.$profile->id.'/review', [
                'decision' => 'approve',
                'notes' => 'Documents verified.',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('verification_reviews', [
            'lawyer_profile_id' => $profile->id,
            'reviewer_id' => $admin->id,
            'decision' => 'approve',
            'new_status' => 'approved',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.approve',
            'subject_type' => LawyerProfile::class,
            'subject_id' => $profile->id,
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $lawyer->id,
            'event_type' => 'verification.approve',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/users/'.$lawyer->public_id.'/status', ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/users/'.$lawyer->public_id.'/roles', ['roles' => ['lawyer', 'staff']])
            ->assertOk()
            ->assertJsonPath('data.roles', ['lawyer', 'staff']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users?search='.rawurlencode($lawyer->name))
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.public_id', $lawyer->public_id);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/users/'.$lawyer->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.roles.0', 'lawyer');

        $this->assertSame('suspended', $lawyer->fresh()->status);
        $this->assertTrue($lawyer->fresh()->hasAnyRole(['lawyer', 'staff']));
    }

    public function test_admin_can_moderate_reviews_and_manage_consultations(): void
    {
        [$customer, $lawyer, $profile, $consultation] = $this->createConsultation();
        $admin = $this->userWithRoles(['admin']);

        $review = ConsultationReview::query()->create([
            'consultation_id' => $consultation->id,
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'rating' => 4,
            'comment' => 'Helpful advice.',
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/reviews?status=pending')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $review->id);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/reviews/'.$review->id.'/moderate', ['decision' => 'hide'])
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');

        $this->assertSame('hidden', $review->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.hide']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/consultations?status=pending_payment')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.public_id', $consultation->public_id);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/consultations/'.$consultation->public_id)
            ->assertOk()
            ->assertJsonPath('data.public_id', $consultation->public_id);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/extend', ['minutes' => 15])
            ->assertOk()
            ->assertJsonPath('data.expected_duration_minutes', $consultation->expected_duration_minutes + 15);

        $replacement = $this->lawyerProfile($this->userWithRoles(['lawyer']), ['display_name' => 'Replacement Counsel']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/reassign', [
                'lawyer_profile_id' => $replacement->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONSULTATION_NOT_REASSIGNABLE');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/force-cancel', [
                'reason_code' => 'admin_override',
                'reason_text' => 'Cancelled by administrator.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('consultation_cancellations', [
            'consultation_id' => $consultation->id,
            'actor_type' => 'admin',
            'reason_code' => 'admin_override',
        ]);
    }

    public function test_admin_can_inspect_payments_webhooks_settings_and_audit_logs(): void
    {
        [$customer, , , $consultation] = $this->createConsultation();
        $admin = $this->userWithRoles(['admin']);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/payments?status=pending')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.public_id', $payment->public_id);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/payments/'.$payment->public_id.'/capture')
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/payments/'.$payment->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $this->actingAs($admin, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/admin/payments/'.$payment->public_id.'/refund', [
                'payment_id' => $payment->id,
                'amount_minor' => $payment->total_minor,
                'reason' => 'Administrative refund.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('refunded', $payment->fresh()->status);

        $this->postJson('/api/v1/webhooks/payments/manual', [
            'id' => 'evt_admin_audit_001',
            'type' => 'payment.captured',
            'data' => ['order_id' => $payment->provider_order_id],
        ])->assertAccepted();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/webhook-events?provider=manual')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.event_id', 'evt_admin_audit_001');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/settings', [
                'key' => 'platform_commission_minor',
                'value' => ['amount_minor' => 1500],
                'description' => 'Platform commission.',
                'is_public' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.key', 'platform_commission_minor')
            ->assertJsonPath('data.value.amount_minor', 1500);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonFragment(['key' => 'platform_commission_minor']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonFragment(['action' => 'setting.updated']);
    }

    /**
     * @return array{0: User, 1: User, 2: LawyerProfile, 3: Consultation}
     */
    private function createConsultation(): array
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        return [
            $customer,
            $lawyer,
            $profile,
            Consultation::query()->where('public_id', $response->json('data.public_id'))->firstOrFail(),
        ];
    }
}
