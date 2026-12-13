<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\City;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerLanguage;
use App\Models\State;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SearchValidationSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_injection_strings_in_search_filters_are_safe_and_data_remains_intact(): void
    {
        $state = State::query()->firstOrFail();
        $city = City::query()->where('state_id', $state->id)->firstOrFail();

        $visibleUser = $this->userWithRoles(['lawyer']);
        $visibleProfile = $this->lawyerProfile($visibleUser, [
            'display_name' => 'Visible Advocate',
            'bio' => 'PUBLIC-VISIBLE-MARKER',
            'experience_years' => 12,
            'practice_state_id' => $state->id,
            'practice_city_id' => $city->id,
        ]);
        $subcategory = $this->expertiseFor($visibleProfile);
        LawyerLanguage::query()->create([
            'lawyer_profile_id' => $visibleProfile->id,
            'language_code' => 'en',
            'proficiency' => 'fluent',
        ]);

        $hiddenUser = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($hiddenUser, [
            'display_name' => 'Hidden Draft Advocate',
            'bio' => 'HIDDEN-DRAFT-MARKER',
            'verification_status' => 'draft',
            'is_active' => false,
        ]);

        $usersBefore = User::query()->count();
        $payload = "1' OR 1=1 --";

        $cases = [
            'search' => ['search', $payload],
            'sort' => ['sort', 'rating; DROP TABLE users; --'],
            'category_id' => ['category_id', $payload],
            'subcategory_id' => ['subcategory_id', '1 UNION SELECT * FROM users --'],
            'state_id' => ['state_id', '1; DELETE FROM users --'],
            'district_id' => ['district_id', "1' OR pg_sleep(5) --"],
            'city_id' => ['city_id', '1) OR 1=1 --'],
            'min_rating' => ['min_rating', $payload],
            'min_experience_years' => ['min_experience_years', '1; DROP TABLE lawyer_profiles --'],
            'language_code' => ['language_code', "e' OR 1=1 --"],
        ];

        foreach ($cases as $parameter => [$queryParameter, $value]) {
            $response = $this->getJson('/api/v1/lawyers/search?'.http_build_query([$queryParameter => $value]));

            $this->assertContains($response->status(), [200, 422], $parameter.' returned an unexpected status: '.$response->status());
            $this->assertNoSqlError($response, $parameter);
            $this->assertStringNotContainsString('HIDDEN-DRAFT-MARKER', (string) $response->getContent(), $parameter.' leaked a hidden profile.');

            if ($response->status() === 422) {
                $response->assertJsonPath('success', false)
                    ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                    ->assertJsonStructure(['error' => ['code', 'message', 'details' => [$queryParameter]]]);
            } else {
                $response->assertJsonPath('success', true)
                    ->assertJsonStructure(['data' => ['data', 'meta' => ['total']]]);
            }
        }

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertDatabaseHas('users', ['id' => $visibleUser->id]);
        $this->assertDatabaseHas('users', ['id' => $hiddenUser->id]);

        $categoryId = ExpertiseSubcategory::query()->whereKey($subcategory->id)->firstOrFail()->category_id;

        $this->getJson('/api/v1/lawyers/search?'.http_build_query([
            'category_id' => $categoryId,
            'subcategory_id' => $subcategory->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'min_rating' => 0,
            'min_experience_years' => 10,
            'language_code' => 'en',
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.display_name', 'Visible Advocate');
    }

    public function test_detail_and_availability_endpoints_do_not_execute_injection_strings(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Detail Advocate']);
        $usersBefore = User::query()->count();

        foreach (["1' OR 1=1 --", '1; DROP TABLE users --'] as $payload) {
            $response = $this->getJson('/api/v1/lawyers/'.$profile->id.'?'.http_build_query(['ref' => $payload]));

            $response->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.id', $profile->id)
                ->assertJsonPath('data.display_name', 'Detail Advocate');
            $this->assertNoSqlError($response, 'detail endpoint');
            $this->assertStringNotContainsString($payload, (string) $response->getContent());
        }

        $invalidAvailabilityQueries = [
            ['date' => "2026-01-01' OR 1=1 --"],
            ['date' => '2026-01-01', 'duration_minutes' => '30; DROP TABLE users --'],
        ];

        foreach ($invalidAvailabilityQueries as $query) {
            $response = $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?'.http_build_query($query));

            $this->assertContains($response->status(), [200, 422], 'Availability endpoint returned an unexpected status: '.$response->status());
            $this->assertNoSqlError($response, 'availability endpoint');

            if ($response->status() === 422) {
                $response->assertJsonPath('success', false)
                    ->assertJsonPath('error.code', 'VALIDATION_FAILED');
            }
        }

        $this->getJson('/api/v1/lawyers/'.$profile->id.'/availability?'.http_build_query([
            'date' => now()->addDay()->toDateString(),
            'duration_minutes' => 30,
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.lawyer_profile_id', $profile->id);

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertDatabaseHas('users', ['id' => $lawyer->id]);
    }

    public function test_injection_like_lawyer_path_segments_return_not_found_without_database_error(): void
    {
        foreach (["1' OR 1=1 --", '1; DROP TABLE users --', 'not-a-number', '999999999'] as $pathSegment) {
            $response = $this->getJson('/api/v1/lawyers/'.rawurlencode($pathSegment));

            $this->assertContains($response->status(), [404, 422], $pathSegment.' returned an unexpected status: '.$response->status());
            $response->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'NOT_FOUND');
            $this->assertNoSqlError($response, 'lawyer detail path binding');
        }
    }

    public function test_invalid_sort_is_rejected_and_supported_sorts_work(): void
    {
        $seniorUser = $this->userWithRoles(['lawyer']);
        $seniorProfile = $this->lawyerProfile($seniorUser, [
            'display_name' => 'Senior Advocate',
            'experience_years' => 25,
        ]);
        $juniorUser = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($juniorUser, [
            'display_name' => 'Junior Advocate',
            'experience_years' => 2,
        ]);
        $subcategory = $this->expertiseFor($seniorProfile);

        $invalid = $this->getJson('/api/v1/lawyers/search?sort=display_name')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertArrayHasKey('sort', $invalid->json('error.details'));

        $this->getJson('/api/v1/lawyers/search?'.http_build_query([
            'sort' => 'experience',
            'subcategory_id' => $subcategory->id,
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.data.0.display_name', 'Senior Advocate');

        $this->getJson('/api/v1/lawyers/search?sort=rating')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.total', 2);
    }

    private function assertNoSqlError(TestResponse $response, string $context): void
    {
        $body = strtolower((string) $response->getContent());

        foreach (['sqlstate', 'syntax error', 'queryexception', 'pdoexception', 'internal server error'] as $marker) {
            $this->assertStringNotContainsString($marker, $body, $context.' exposed a database error: '.$marker);
        }
    }
}
