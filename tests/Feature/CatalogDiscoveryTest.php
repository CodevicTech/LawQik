<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\City;
use App\Models\District;
use App\Models\ExpertiseCategory;
use App\Models\LawyerLanguage;
use App\Models\State;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogDiscoveryTest extends TestCase
{
    public function test_named_court_filters_use_the_lawyers_selected_courts(): void
    {
        $district = District::query()->where('is_active', true)->firstOrFail();
        $profile = $this->lawyerProfile($this->userWithRoles(['lawyer']), [
            'practice_courts' => ['supreme', 'high', 'district'],
            'high_court' => 'Delhi High Court',
            'court_district_id' => $district->id,
        ]);

        $this->getJson('/api/v1/courts/high')->assertOk()->assertJsonFragment(['Delhi High Court']);
        $this->getJson('/api/v1/lawyers/search?court=high&high_court=Delhi%20High%20Court')
            ->assertOk()->assertJsonPath('data.data.0.high_court', 'Delhi High Court');
        $this->getJson('/api/v1/lawyers/search?court=high&high_court=Bombay%20High%20Court')
            ->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/lawyers/search?'.http_build_query([
            'court' => 'district', 'state_id' => $district->state_id, 'district_id' => $district->id,
        ]))->assertOk()->assertJsonPath('data.data.0.court_district', $district->name);
        $this->getJson('/api/v1/lawyers/'.$profile->id)
            ->assertOk()->assertJsonPath('data.court_district_id', $district->id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_live_phone_only_lawyer_is_visible_until_heartbeat_expires_and_council_is_private(): void
    {
        $district = District::where('is_active', true)->firstOrFail();
        $user = $this->userWithRoles(['lawyer'], ['email' => null, 'phone_e164' => '+919123451212', 'account_type' => 'lawyer']);
        $profile = $this->lawyerProfile($user, ['bar_council' => 'Private Council', 'bar_registration_number' => 'PRIVATE-111', 'court_district_id' => $district->id]);
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/lawyer/presence', ['status' => 'online'])->assertOk();
        $this->actingAs($this->userWithRoles(['customer']), 'sanctum')->getJson('/api/v1/lawyers/search?online_only=1')->assertOk()->assertJsonPath('data.data.0.id', $profile->id)->assertJsonPath('data.data.0.can_consult_now', true)->assertJsonPath('data.data.0.district_name', $district->name)->assertJsonPath('data.data.0.state_name', $district->state->name)->assertJsonMissingPath('data.data.0.bar_council')->assertJsonMissingPath('data.data.0.bar_registration_number');
        $this->travel(3)->minutes();
        $this->getJson('/api/v1/lawyers/search?online_only=1')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/v1/lawyers/'.$profile->id)->assertOk()->assertJsonPath('data.is_online', false)->assertJsonMissingPath('data.bar_council');
    }

    public function test_lawyer_can_save_profile_details_and_photo_in_one_multipart_request(): void
    {
        Storage::fake('object');
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $photo = UploadedFile::fake()->createWithContent('lawyer.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $this->actingAs($lawyer, 'sanctum')
            ->post('/api/v1/lawyer/profile', ['_method' => 'PUT', 'photo' => $photo, 'display_name' => 'Updated Advocate', 'experience_years' => '8', 'public_phone' => '+919123450000'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Updated Advocate')
            ->assertJsonPath('data.public_phone', '+919123450000');
        $avatar = $lawyer->fresh()->avatar;
        $this->assertSame('lawyer_profile_photo', $avatar->purpose);
        $url = $this->getJson('/api/v1/lawyers/'.$profile->id)->assertOk()->json('data.profile_photo_url');
        $served = $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($avatar->checksum_sha256, hash('sha256', $served->getContent()));
        $this->assertSame(8, $profile->fresh()->experience_years);
    }

    public function test_public_catalog_endpoints_return_seeded_reference_data(): void
    {
        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['name' => 'Civil Law']);

        $category = ExpertiseCategory::query()->where('name', 'Civil Law')->firstOrFail();

        $this->getJson('/api/v1/categories/'.$category->id.'/subcategories')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Contract Dispute']);

        $this->getJson('/api/v1/locations/countries')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v1/locations/states')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v1/languages')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v1/consultation-types')
            ->assertOk()
            ->assertJsonFragment(['code' => 'video']);
    }

    public function test_lawyer_search_returns_only_approved_active_profiles_and_supports_filters(): void
    {
        $user = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($user, ['display_name' => 'Filters Advocate', 'experience_years' => 12]);
        $subcategory = $this->expertiseFor($profile);
        LawyerLanguage::query()->create([
            'lawyer_profile_id' => $profile->id,
            'language_code' => 'en',
            'proficiency' => 'fluent',
        ]);
        $this->onlinePresence($profile);

        $draftUser = $this->userWithRoles(['lawyer']);
        $draftProfile = $this->lawyerProfile($draftUser, [
            'display_name' => 'Draft Advocate',
            'verification_status' => 'draft',
            'is_active' => false,
        ]);

        $this->getJson('/api/v1/lawyers/search?subcategory_id='.$subcategory->id.'&online_only=1&language_code=en&min_experience_years=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.display_name', 'Filters Advocate');

        $this->getJson('/api/v1/lawyers/'.$profile->id)
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Filters Advocate')
            ->assertJsonPath('data.experience_years', 12)
            ->assertJsonPath('data.is_online', true)
            ->assertJsonPath('data.reviews_count', 0);

        $this->getJson('/api/v1/lawyers/'.$draftProfile->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?date='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.lawyer_profile_id', $profile->id);
    }

    public function test_court_search_uses_lawyer_preferences_and_only_exposes_the_public_number(): void
    {
        $lawyer = $this->userWithRoles(['lawyer'], ['phone_e164' => '+919876543210']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Public Contact Advocate']);
        $this->onlinePresence($profile);
        $this->getJson('/api/v1/lawyers/'.$profile->id)->assertJsonPath('data.public_phone', null);

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/profile', [
                'public_phone' => '+919876543211',
                'practice_courts' => ['high'],
            ])->assertOk();

        $other = $this->lawyerProfile($this->userWithRoles(['lawyer']), [
            'practice_courts' => ['supreme'],
        ]);
        $this->onlinePresence($other);

        $this->actingAs($this->userWithRoles(['customer']), 'sanctum')
            ->getJson('/api/v1/lawyers/search?court=high&online_only=1')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.display_name', 'Public Contact Advocate')
            ->assertJsonPath('data.data.0.public_phone', '+919876543211')
            ->assertJsonPath('data.data.0.is_online', true)
            ->assertJsonMissing(['phone_e164' => '+919876543210']);
    }

    public function test_lawyer_search_supports_district_filter(): void
    {
        $state = State::query()->firstOrFail();
        $district = District::query()->where('state_id', $state->id)->firstOrFail();
        $city = City::query()->where('district_id', $district->id)->firstOrFail();

        $user = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($user, [
            'display_name' => 'District Advocate',
            'practice_state_id' => $state->id,
            'practice_city_id' => $city->id,
        ]);

        $otherUser = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($otherUser, ['display_name' => 'Outside Advocate']);

        $this->getJson('/api/v1/lawyers/search?district_id='.$district->id)
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.display_name', 'District Advocate');
    }

    public function test_customer_can_block_and_unblock_a_lawyer(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/lawyers/'.$profile->id.'/block', ['reason' => 'Conflict of interest'])
            ->assertOk();

        $this->assertDatabaseHas('user_blocks', [
            'blocker_id' => $customer->id,
            'blocked_id' => $lawyer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->deleteJson('/api/v1/lawyers/'.$profile->id.'/block')
            ->assertOk();

        $this->assertDatabaseMissing('user_blocks', [
            'blocker_id' => $customer->id,
            'blocked_id' => $lawyer->id,
        ]);
    }

    public function test_location_filters_require_existing_records(): void
    {
        $state = State::query()->firstOrFail();

        $this->getJson('/api/v1/locations/states/'.$state->id.'/districts')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/lawyers/search?language_code=zz')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
}
