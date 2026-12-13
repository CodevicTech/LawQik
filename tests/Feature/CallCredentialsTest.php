<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CallParticipant;
use App\Models\CallSession;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\User;
use Tests\TestCase;

class CallCredentialsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(now()->startOfSecond());

        config([
            'webrtc.provider' => 'webrtc',
            'webrtc.stun_urls' => ['stun:stun.example.test:3478'],
            'webrtc.turn_url' => 'turn:turn.example.test:3478?transport=udp',
            'webrtc.turn_secret' => 'test-turn-secret',
            'webrtc.credential_ttl_seconds' => 300,
            'webrtc.recording_enabled' => false,
            'webrtc.recording_requires_consent' => true,
        ]);
    }

    public function test_assigned_customer_receives_valid_ice_servers_and_expiry(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        [$session] = $this->callSessionWithParticipants($consultation, $customer, $lawyer);

        $response = $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/call/credentials')
            ->assertOk()
            ->assertJsonPath('data.provider', 'webrtc')
            ->assertJsonPath('data.room_name', $session->room_name)
            ->assertJsonPath('data.recording_enabled', false)
            ->assertJsonPath('data.can_record', false)
            ->assertJsonPath('data.ice_servers.0.urls.0', 'stun:stun.example.test:3478')
            ->assertJsonPath('data.ice_servers.0.urls.1', 'turn:turn.example.test:3478?transport=udp');

        $data = $response->json('data');
        $username = $data['ice_servers'][0]['username'];
        $this->assertMatchesRegularExpression('/^\d+:\d+$/', $username);
        [$expiryEpoch, $subjectUserId] = explode(':', $username, 2);
        $this->assertSame((string) $customer->id, $subjectUserId);
        $this->assertSame((string) now()->addSeconds(300)->getTimestamp(), $expiryEpoch);
        $this->assertSame(now()->addSeconds(300)->toIso8601String(), $data['expires_at']);
        $this->assertNotEmpty($data['ice_servers'][0]['credential']);
    }

    public function test_assigned_lawyer_receives_credentials(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('active');
        [$session] = $this->callSessionWithParticipants($consultation, $customer, $lawyer);

        $response = $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/call/credentials')
            ->assertOk()
            ->assertJsonPath('data.room_name', $session->room_name)
            ->assertJsonPath('data.provider', 'webrtc');

        [, $subjectUserId] = explode(':', $response->json('data.ice_servers.0.username'), 2);
        $this->assertSame((string) $lawyer->id, $subjectUserId);
    }

    public function test_non_participants_including_staff_are_forbidden(): void
    {
        [, , $consultation] = $this->consultationWithParticipants('accepted');
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';
        $admin = $this->userWithRoles(['admin']);
        $outsider = $this->userWithRoles(['customer']);

        $this->actingAs($admin, 'sanctum')
            ->getJson($endpoint)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($outsider, 'sanctum')
            ->getJson($endpoint)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_terminal_consultations_conflict(): void
    {
        foreach (['completed', 'cancelled', 'refunded', 'expired'] as $status) {
            [$customer, , $consultation] = $this->consultationWithParticipants($status);

            $this->actingAs($customer, 'sanctum')
                ->getJson('/api/v1/consultations/'.$consultation->public_id.'/call/credentials')
                ->assertConflict()
                ->assertJsonPath('error.code', 'CONSULTATION_CLOSED');
        }
    }

    public function test_hmac_credential_matches_expected_computation(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $this->callSessionWithParticipants($consultation, $customer, $lawyer);

        $data = $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/call/credentials')
            ->assertOk()
            ->json('data');

        $username = $data['ice_servers'][0]['username'];
        $expected = base64_encode(hash_hmac('sha256', $username, (string) config('webrtc.turn_secret'), true));
        $this->assertSame($expected, $data['ice_servers'][0]['credential']);
        $this->assertStringNotContainsString((string) config('webrtc.turn_secret'), json_encode($data));
    }

    public function test_recording_is_disabled_without_explicit_consent_even_when_config_enabled(): void
    {
        config(['webrtc.recording_enabled' => true]);
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        [, $customerParticipant, $lawyerParticipant] = $this->callSessionWithParticipants($consultation, $customer, $lawyer);
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false)
            ->assertJsonPath('data.can_record', false);

        $customerParticipant->update(['recording_consented_at' => now()]);

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false);

        $lawyerParticipant->update(['recording_consented_at' => now()]);

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', true)
            ->assertJsonPath('data.can_record', false);
    }

    public function test_credentials_expire_after_ttl(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $this->callSessionWithParticipants($consultation, $customer, $lawyer);
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';

        $first = $this->actingAs($customer, 'sanctum')->getJson($endpoint)->assertOk()->json('data');
        [$firstExpiry] = explode(':', $first['ice_servers'][0]['username'], 2);

        $this->travelTo(now()->addSeconds(301));
        $this->assertGreaterThan((int) $firstExpiry, now()->getTimestamp());

        $second = $this->actingAs($customer, 'sanctum')->getJson($endpoint)->assertOk()->json('data');
        [$secondExpiry] = explode(':', $second['ice_servers'][0]['username'], 2);
        $this->assertGreaterThan((int) $firstExpiry, (int) $secondExpiry);
    }

    public function test_consultation_resource_exposes_numeric_id(): void
    {
        [$customer, , $consultation] = $this->consultationWithParticipants('accepted');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $consultation->id)
            ->assertJsonPath('data.public_id', $consultation->public_id);
    }

    /**
     * @return array{0: User, 1: User, 2: Consultation}
     */
    private function consultationWithParticipants(string $status): array
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $consultation = Consultation::query()->create([
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => $status,
            'expected_duration_minutes' => $type->initial_minutes,
            'price_snapshot' => [],
            'tax_snapshot' => [],
            'commission_snapshot' => [],
            'total_minor' => 10_000,
            'currency' => 'INR',
        ]);

        return [$customer, $lawyer, $consultation];
    }

    /**
     * @return array{0: CallSession, 1: CallParticipant, 2: CallParticipant}
     */
    private function callSessionWithParticipants(Consultation $consultation, User $customer, User $lawyer): array
    {
        $session = CallSession::query()->create([
            'consultation_id' => $consultation->id,
            'attempt_no' => 1,
            'provider' => 'webrtc',
            'room_name' => 'consultation-'.$consultation->public_id.'-1',
            'status' => 'connected',
            'started_at' => now(),
        ]);
        $customerParticipant = CallParticipant::query()->create([
            'call_session_id' => $session->id,
            'user_id' => $customer->id,
            'role' => 'customer',
        ]);
        $lawyerParticipant = CallParticipant::query()->create([
            'call_session_id' => $session->id,
            'user_id' => $lawyer->id,
            'role' => 'lawyer',
        ]);

        return [$session, $customerParticipant, $lawyerParticipant];
    }
}
