<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerAvailabilityOverride;
use App\Models\LawyerPresence;
use App\Models\PriceRule;
use Tests\TestCase;

class PricingAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_chat_quotes_match_the_public_packages(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $packages = collect($this->getJson('/api/v1/consultation-packages')->assertOk()->json('data'))
            ->where('type_code', 'chat')->pluck('price_minor', 'duration_minutes');
        foreach ([15 => 29900, 30 => 54900, 45 => 74900] as $duration => $price) {
            $this->assertSame($price, $packages[$duration]);
            $this->actingAs($customer, 'sanctum')->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'chat', 'subcategory_id' => $subcategory->id,
                'duration_minutes' => $duration,
            ])->assertOk()->assertJsonPath('data.base_minor', $price);
        }
    }

    public function test_customer_can_get_a_price_quote_with_tax_and_commission_snapshot(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.base_minor', 199800)
            ->assertJsonPath('data.tax_minor', 35964)
            ->assertJsonPath('data.total_minor', 235764)
            ->assertJsonPath('data.currency', 'INR')
            ->assertJsonPath('data.price_snapshot.commission_minor', 29970);

        $this->assertDatabaseCount('price_quotes', 1);
    }

    public function test_custom_duration_price_rule_is_used_for_matching_duration(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        PriceRule::query()->create([
            'scope_type' => 'global',
            'scope_id' => null,
            'consultation_type_id' => $type->id,
            'duration_minutes' => 45,
            'amount_minor' => 350000,
            'currency' => 'INR',
            'effective_from' => now()->subDay(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 45,
            ])
            ->assertOk()
            ->assertJsonPath('data.duration_minutes', 45)
            ->assertJsonPath('data.base_minor', 350000)
            ->assertJsonPath('data.price_snapshot.price_rule.duration_minutes', 45);
    }

    public function test_price_quote_fails_when_no_active_price_rule_exists(): void
    {
        PriceRule::query()->update(['is_active' => false]);
        ConsultationPackage::query()->update(['is_active' => false]);

        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertServiceUnavailable()
            ->assertJsonPath('error.code', 'PRICE_RULE_MISSING');
    }

    public function test_lawyer_can_replace_weekly_availability_and_public_slots_reflect_it(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $date = now()->addDay()->toDateString();
        $dayOfWeek = (int) now()->addDay()->dayOfWeek;

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/availability', [
                'slots' => [[
                    'day_of_week' => $dayOfWeek,
                    'start_time' => '10:00',
                    'end_time' => '12:00',
                    'is_active' => true,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.slots.0.day_of_week', $dayOfWeek)
            ->assertJsonPath('data.slots.0.start_time', '10:00:00')
            ->assertJsonPath('data.slots.0.end_time', '12:00:00');

        $this->assertDatabaseCount('lawyer_availabilities', 1);

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?date='.$date.'&duration_minutes=30')
            ->assertOk()
            ->assertJsonPath('data.lawyer_profile_id', $profile->id)
            ->assertJsonPath('data.date', $date)
            ->assertJsonPath('data.slots.0.start', $date.'T10:00:00+00:00');
    }

    public function test_two_weekdays_survive_reload_and_edit_and_both_appear_in_indian_calendar(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $sunday = now('Asia/Kolkata')->next('Sunday');
        $monday = $sunday->copy()->addDay();
        $slot = ['start_time' => '09:00', 'end_time' => '12:00', 'timezone' => 'Asia/Kolkata', 'is_active' => true];
        $path = '/api/v1/lawyer/availability';
        $data = ['accepts_instant' => true, 'instant_modes' => ['chat', 'voice', 'video'],
            'slots' => [['day_of_week' => 1] + $slot, ['day_of_week' => 0] + $slot]];
        $this->actingAs($lawyer, 'sanctum')->putJson($path, $data)->assertOk()->assertJsonCount(2, 'data.slots');
        $this->getJson($path)->assertOk()->assertJsonPath('data.slots.0.day_of_week', 0)->assertJsonPath('data.slots.1.day_of_week', 1);
        $data['slots'][0]['start_time'] = '10:30';
        $this->putJson($path, $data)->assertOk();
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.slots')->assertJsonPath('data.slots.0.start_time', '09:00:00')
            ->assertJsonPath('data.slots.1.start_time', '10:30:00');
        foreach ([[$sunday, '09:00'], [$monday, '10:30']] as [$day, $start]) {
            $date = $day->toDateString();
            $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?timezone=Asia%2FKolkata&date='.$date.'&duration_minutes=30')
                ->assertOk()->assertJsonPath('data.slots.0.start', $date.'T'.$start.':00+05:30');
        }
    }

    public function test_invalid_hours_are_rejected_and_indian_afternoon_hours_are_bookable(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $date = now('Asia/Kolkata')->addDays(2);
        $slot = ['day_of_week' => $date->dayOfWeek, 'timezone' => 'Asia/Kolkata', 'start_time' => '14:00', 'end_time' => '15:00'];
        $this->actingAs($lawyer, 'sanctum')->putJson('/api/v1/lawyer/availability', ['slots' => [$slot, $slot]])->assertStatus(422);
        $this->putJson('/api/v1/lawyer/availability', ['slots' => [$slot]])->assertOk();
        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?date='.$date->toDateString().'&duration_minutes=45')->assertOk()->assertJsonCount(1, 'data.slots')->assertJsonPath('data.slots.0.start', $date->toDateString().'T14:00:00+05:30');
    }

    public function test_availability_override_blocks_public_slots_until_deleted(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $date = now()->addDay()->toDateString();
        $dayOfWeek = (int) now()->addDay()->dayOfWeek;

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/availability', [
                'slots' => [[
                    'day_of_week' => $dayOfWeek,
                    'start_time' => '10:00',
                    'end_time' => '12:00',
                ]],
            ])
            ->assertOk();

        $override = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/availability/overrides', [
                'date' => $date,
                'start_time' => '10:00',
                'end_time' => '11:00',
                'is_blocked' => true,
                'reason' => 'Court hearing',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_blocked', true)
            ->assertJsonPath('data.reason', 'Court hearing');

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?date='.$date.'&duration_minutes=30')
            ->assertOk()
            ->assertJsonCount(0, 'data.slots');

        $this->actingAs($lawyer, 'sanctum')
            ->deleteJson('/api/v1/lawyer/availability/overrides/'.$override->json('data.id'))
            ->assertOk();

        $this->assertDatabaseMissing('lawyer_availability_overrides', [
            'id' => $override->json('data.id'),
        ]);

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?date='.$date.'&duration_minutes=30')
            ->assertOk()
            ->assertJsonFragment(['start' => $date.'T10:00:00+00:00']);
    }

    public function test_lawyer_presence_defaults_to_offline_and_can_be_updated(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/presence')
            ->assertOk()
            ->assertJsonPath('data.status', 'offline')
            ->assertJsonPath('data.current_load', 0)
            ->assertJsonPath('data.auto_assign_enabled', true);

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/presence', [
                'status' => 'online',
                'max_concurrent' => 5,
                'auto_assign_enabled' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'online')
            ->assertJsonPath('data.max_concurrent', 5);

        $this->assertDatabaseHas('lawyer_presence', [
            'lawyer_profile_id' => $profile->id,
            'status' => 'online',
            'max_concurrent' => 5,
        ]);

        LawyerPresence::query()->where('lawyer_profile_id', $profile->id)->update(['current_load' => 5]);

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/presence', [
                'status' => 'busy',
                'max_concurrent' => 5,
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'PRESENCE_LOAD_FULL');
    }

    public function test_public_availability_requires_a_date(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.date.0', 'The date field is required.');
    }

    public function test_lawyer_cannot_delete_another_lawyers_override(): void
    {
        $owner = $this->userWithRoles(['lawyer']);
        $ownerProfile = $this->lawyerProfile($owner);

        $override = LawyerAvailabilityOverride::query()->create([
            'lawyer_profile_id' => $ownerProfile->id,
            'date' => now()->addDay()->toDateString(),
            'is_blocked' => true,
        ]);

        $otherLawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($otherLawyer);

        $this->actingAs($otherLawyer, 'sanctum')
            ->deleteJson('/api/v1/lawyer/availability/overrides/'.$override->id)
            ->assertNotFound();

        $this->assertDatabaseHas('lawyer_availability_overrides', ['id' => $override->id]);
    }
}
