<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FixedSessionConsultationTest extends AdminTestCase
{
    public function test_seeded_sessions_are_fixed_and_packages_cover_every_allowed_duration(): void
    {
        $types = ConsultationType::query()->whereIn('code', ['chat', 'voice', 'video'])->get();

        $this->assertCount(3, $types);

        foreach ($types as $type) {
            $this->assertSame('fixed_block', $type->billing_mode);
            $this->assertContains($type->initial_minutes, ConsultationPackage::ALLOWED_DURATIONS);
        }

        $this->assertSame(9, ConsultationPackage::query()->where('is_active', true)->count());

        foreach ([15, 30, 45] as $duration) {
            $this->assertSame(3, ConsultationPackage::query()->where('duration_minutes', $duration)->count());
        }
    }

    public function test_price_quotes_use_fixed_package_prices_for_fifteen_thirty_and_forty_five_minutes(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $expected = [
            15 => ['base' => 99900, 'total' => 117882, 'package' => false],
            30 => ['base' => 199800, 'total' => 235764, 'package' => true],
            45 => ['base' => 299700, 'total' => 353646, 'package' => true],
        ];

        foreach ($expected as $duration => $amounts) {
            $response = $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/pricing/quote', [
                    'consultation_type_code' => 'video',
                    'subcategory_id' => $subcategory->id,
                    'duration_minutes' => $duration,
                ])
                ->assertOk()
                ->assertJsonPath('data.duration_minutes', $duration)
                ->assertJsonPath('data.base_minor', $amounts['base'])
                ->assertJsonPath('data.total_minor', $amounts['total']);

            if ($amounts['package']) {
                $response->assertJsonPath('data.price_snapshot.package.duration_minutes', $duration);
            } else {
                $this->assertNull($response->json('data.price_snapshot.package'));
            }
        }
    }

    public function test_quote_rejects_a_duration_that_is_not_fifteen_thirty_or_forty_five(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 20,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.duration_minutes.0', 'The selected duration minutes is invalid.');
    }

    public function test_appointment_booking_rejects_a_duration_that_is_not_fifteen_thirty_or_forty_five(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
                'duration_minutes' => 20,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.duration_minutes.0', 'The selected duration minutes is invalid.');
    }

    public function test_instant_booking_creates_a_fixed_fifteen_minute_session(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.expected_duration_minutes', 15)
            ->assertJsonPath('data.billed_minutes', 15)
            ->assertJsonPath('data.total_minor', 117882);

        $consultation = Consultation::query()->latest('id')->firstOrFail();
        $this->assertSame(15, (int) $consultation->price_snapshot['duration_minutes']);
    }

    public function test_instant_booking_accepts_a_thirty_minute_session_and_preferred_lawyer(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);
        $this->onlinePresence($profile);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 30,
                'preferred_lawyer_profile_id' => $profile->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.expected_duration_minutes', 30)
            ->assertJsonPath('data.billed_minutes', 30);

        $consultation = Consultation::query()->latest('id')->firstOrFail();

        $this->assertSame(30, (int) $consultation->price_snapshot['duration_minutes']);
        $this->assertSame(
            $profile->id,
            (int) data_get($consultation->metadata, 'preferred_lawyer_profile_id'),
        );
    }

    public function test_instant_booking_rejects_an_invalid_session_duration(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'duration_minutes' => 20,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.duration_minutes.0', 'The selected duration minutes is invalid.');
    }

    public function test_ending_a_session_does_not_charge_for_extra_minutes(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => 'active',
            'started_at' => now()->subMinutes(50),
            'expected_duration_minutes' => 30,
            'billed_minutes' => 30,
            'price_snapshot' => ['duration_minutes' => 30],
            'tax_snapshot' => [],
            'commission_snapshot' => [],
            'total_minor' => 235764,
            'tax_minor' => 35964,
            'platform_commission_minor' => 29970,
            'lawyer_payout_minor' => 169830,
            'currency' => 'INR',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/end')
            ->assertOk()
            ->assertJsonPath('data.billed_minutes', 30);

        $fresh = $consultation->fresh();

        $this->assertSame(30, $fresh->billed_minutes);
        $this->assertGreaterThanOrEqual(45, $fresh->actual_duration_minutes);
        $this->assertSame(235764, $fresh->total_minor);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, (int) DB::table('payments')->where('consultation_id', $consultation->id)->sum('total_minor'));
    }

    public function test_admin_pricing_rejects_the_legacy_per_minute_billing_mode(): void
    {
        $admin = $this->adminUser();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.consultation-types.update', $type), [
                'code' => 'video',
                'name' => 'Video call',
                'default_duration_minutes' => 15,
                'billing_mode' => 'per_minute',
                'initial_minutes' => 15,
                'increment_minutes' => 15,
                'grace_minutes' => 2,
                'sort_order' => 3,
                'is_active' => 1,
            ])
            ->assertSessionHasErrors(['billing_mode']);
    }

    public function test_admin_cannot_extend_a_session_to_a_non_fixed_total(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => 'accepted',
            'expected_duration_minutes' => 30,
            'billed_minutes' => 30,
            'price_snapshot' => [],
            'tax_snapshot' => [],
            'commission_snapshot' => [],
            'total_minor' => 235764,
            'currency' => 'INR',
        ]);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/extend', ['minutes' => 5])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/extend', ['minutes' => 15])
            ->assertOk()
            ->assertJsonPath('data.expected_duration_minutes', 45);
    }
}
