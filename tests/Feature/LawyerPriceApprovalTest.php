<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerPriceChangeRequest;
use App\Models\PriceRule;
use App\Models\SystemSetting;

class LawyerPriceApprovalTest extends AdminTestCase
{
    public function test_lawyer_can_save_nine_rates_and_invalid_batch_rolls_back(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        SystemSetting::query()->updateOrCreate(['key' => 'pricing.chat_min_amount_minor'], [
            'value' => ['value' => 40000], 'description' => 'Chat floor', 'is_public' => false,
        ]);
        $prices = [];
        foreach (['voice', 'video', 'chat'] as $code) {
            foreach ([15, 30, 45] as $minutes) {
                $prices[] = ['consultation_type_code' => $code, 'duration_minutes' => $minutes, 'requested_amount_minor' => 60000 + $minutes];
            }
        }
        $invalid = $prices;
        $invalid[8]['requested_amount_minor'] = 100;
        $this->actingAs($lawyer, 'sanctum')->putJson('/api/v1/lawyer/pricing', ['prices' => $invalid])->assertUnprocessable();
        $this->assertDatabaseMissing('price_rules', ['scope_type' => 'lawyer', 'scope_id' => $profile->id]);
        $this->putJson('/api/v1/lawyer/pricing', ['prices' => $prices])->assertOk()->assertJsonCount(9, 'data.approved_prices');
        $this->assertSame(9, PriceRule::query()->where('scope_type', 'lawyer')->where('scope_id', $profile->id)->where('is_active', true)->count());
    }

    public function test_lawyer_can_view_approved_prices_pending_requests_and_chat_floor(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        PriceRule::query()->create([
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'amount_minor' => 75000,
            'currency' => 'INR',
            'effective_from' => now()->subDay(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        LawyerPriceChangeRequest::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 45,
            'current_amount_minor' => 75000,
            'requested_amount_minor' => 90000,
            'currency' => 'INR',
            'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
        ]);

        SystemSetting::query()->create([
            'key' => 'pricing.chat_min_amount_minor',
            'value' => ['value' => 50000],
            'description' => 'Chat floor',
            'is_public' => false,
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/pricing')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.approved_prices.0.consultation_type_code', 'chat')
            ->assertJsonPath('data.approved_prices.0.amount_minor', 75000)
            ->assertJsonPath('data.approved_prices.0.status', 'approved')
            ->assertJsonPath('data.pending_requests.0.status', 'requested')
            ->assertJsonPath('data.pending_requests.0.requested_amount_minor', 90000)
            ->assertJsonPath('data.minimum_chat_amount_minor', 50000);
    }

    public function test_lawyer_can_set_direct_booking_price_but_cannot_bypass_floor_or_fixed_durations(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        SystemSetting::query()->create([
            'key' => 'pricing.chat_min_amount_minor',
            'value' => ['value' => 40000],
            'description' => 'Chat floor',
            'is_public' => false,
        ]);

        $created = $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/lawyer/pricing/requests', [
                'consultation_type_code' => 'chat',
                'duration_minutes' => 30,
                'requested_amount_minor' => 50000,
                'notes' => 'Experienced corporate lawyer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.consultation_type_code', 'chat')
            ->assertJsonPath('data.requested_amount_minor', 50000);

        $this->assertDatabaseHas('lawyer_price_change_requests', [
            'public_id' => $created->json('data.public_id'),
            'status' => 'approved',
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/lawyer/pricing/requests', [
                'consultation_type_code' => 'chat',
                'duration_minutes' => 30,
                'requested_amount_minor' => 55000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('price_rules', ['scope_type' => 'lawyer', 'scope_id' => $lawyer->lawyerProfile->id, 'duration_minutes' => 30, 'amount_minor' => 55000]);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/lawyer/pricing/requests', [
                'consultation_type_code' => 'chat',
                'duration_minutes' => 30,
                'requested_amount_minor' => 30000,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.requested_amount_minor.0', 'The requested price must be at least 40000 minor units.');

        $response = $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/lawyer/pricing/requests', [
                'consultation_type_code' => 'chat',
                'duration_minutes' => 20,
                'requested_amount_minor' => 60000,
            ])
            ->assertUnprocessable();

        $this->assertArrayHasKey('duration_minutes', $response->json('error.details'));
    }

    public function test_admin_approval_activates_lawyer_price_and_publishes_notification(): void
    {
        $admin = $this->adminUser();
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        $priceRequest = LawyerPriceChangeRequest::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'current_amount_minor' => 60000,
            'requested_amount_minor' => 80000,
            'currency' => 'INR',
            'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.lawyer-price-requests.review', $priceRequest), [
                'decision' => 'approve',
                'admin_notes' => 'Approved after verification',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lawyer_price_change_requests', [
            'id' => $priceRequest->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'admin_notes' => 'Approved after verification',
        ]);

        $this->assertDatabaseHas('price_rules', [
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'amount_minor' => 80000,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'lawyer_price.approve']);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $lawyer->id,
            'event_type' => 'lawyer_price.approve',
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/pricing')
            ->assertOk()
            ->assertJsonPath('data.approved_prices.0.amount_minor', 80000);
    }

    public function test_admin_rejection_keeps_existing_price_and_notifies_lawyer(): void
    {
        $admin = $this->adminUser();
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        PriceRule::query()->create([
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'amount_minor' => 60000,
            'currency' => 'INR',
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $priceRequest = LawyerPriceChangeRequest::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'current_amount_minor' => 60000,
            'requested_amount_minor' => 90000,
            'currency' => 'INR',
            'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.lawyer-price-requests.review', $priceRequest), [
                'decision' => 'reject',
                'admin_notes' => 'Please provide more details',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lawyer_price_change_requests', ['id' => $priceRequest->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('price_rules', [
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'amount_minor' => 60000,
        ]);
        $this->assertDatabaseMissing('price_rules', [
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'amount_minor' => 90000,
        ]);
        $this->assertDatabaseHas('notifications', ['user_id' => $lawyer->id, 'event_type' => 'lawyer_price.reject']);
    }

    public function test_only_admin_can_review_price_requests(): void
    {
        $staff = $this->staffUser();
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        $priceRequest = LawyerPriceChangeRequest::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'current_amount_minor' => 60000,
            'requested_amount_minor' => 80000,
            'currency' => 'INR',
            'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
        ]);

        $this->actingAs($staff)
            ->post(route('admin.lawyer-price-requests.review', $priceRequest), ['decision' => 'approve'])
            ->assertForbidden();

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/pricing')
            ->assertOk();

        $customer = $this->userWithRoles(['customer']);
        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/lawyer/pricing')
            ->assertForbidden();
    }

    public function test_chat_floor_blocks_low_base_prices_and_approved_lawyer_price_is_used(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        SystemSetting::query()->create([
            'key' => 'pricing.chat_min_amount_minor',
            'value' => ['value' => 70000],
            'description' => 'Chat floor',
            'is_public' => false,
        ]);

        PriceRule::query()->create([
            'scope_type' => 'lawyer',
            'scope_id' => $profile->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'amount_minor' => 60000,
            'currency' => 'INR',
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 30,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.base_minor.0', 'The base price must be at least 70000 minor units.');

        PriceRule::query()
            ->where('scope_type', 'lawyer')
            ->where('scope_id', $profile->id)
            ->update(['amount_minor' => 90000]);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('data.base_minor', 90000)
            ->assertJsonPath('data.price_snapshot.price_rule.scope_type', 'lawyer');
    }
}
