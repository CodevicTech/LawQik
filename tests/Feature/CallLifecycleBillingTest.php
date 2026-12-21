<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CallParticipant;
use App\Models\CallSession;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class CallLifecycleBillingTest extends TestCase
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
            'webrtc.turn_secret' => 'call-lifecycle-turn-secret',
            'webrtc.credential_ttl_seconds' => 60,
            'webrtc.recording_enabled' => false,
            'webrtc.recording_requires_consent' => true,
        ]);
    }

    public function test_completing_a_consultation_releases_its_reserved_slot(): void
    {
        [, $lawyer, $consultation] = $this->consultationWithParticipants('active');
        $service = app(\App\Services\ConsultationService::class);
        $service->addBusySlot($consultation);
        $this->assertDatabaseHas('lawyer_busy_slots', ['consultation_id' => $consultation->id]);

        $service->transition($consultation, 'completed', 'lawyer', $lawyer->id, 'active');

        $this->assertDatabaseMissing('lawyer_busy_slots', ['consultation_id' => $consultation->id]);
    }

    public function test_active_sessions_are_admin_only_and_exclude_signaling_data(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('active');
        $session = $this->createRingingSession($consultation, $customer, $lawyer);
        $session->update(['metadata' => ['offer_sdp' => 'private-signaling-marker']]);
        [, , $closed] = $this->consultationWithParticipants('completed');

        $this->actingAs($lawyer)->get('/admin/active-sessions')->assertForbidden();
        $admin = $this->userWithRoles(['admin'], ['account_type' => 'staff']);
        $this->actingAs($admin)->get('/admin/active-sessions')->assertOk()
            ->assertSee($consultation->public_id)->assertSee('Ringing')
            ->assertDontSee($closed->public_id)->assertDontSee('private-signaling-marker');
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/consultations/{$consultation->public_id}/call/session")->assertForbidden();
    }

    public function test_call_invite_answer_ice_and_end_lifecycle(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $baseEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/call';

        $invite = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson($baseEndpoint.'/invite', ['sdp' => 'v=0', 'mode' => 'video'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ringing')
            ->assertJsonPath('data.attempt_no', 1)
            ->assertJsonPath('data.connected_at', null)
            ->assertJsonPath('data.ended_at', null);

        $sessionPublicId = $invite->json('data.public_id');
        $session = CallSession::query()->where('public_id', $sessionPublicId)->firstOrFail();

        $this->assertNull($session->started_at);
        $this->assertSame('consultation-'.$consultation->public_id.'-1', $session->room_name);
        $this->assertDatabaseHas('call_participants', [
            'call_session_id' => $session->id,
            'user_id' => $customer->id,
            'role' => 'customer',
        ]);
        $this->assertDatabaseHas('call_participants', [
            'call_session_id' => $session->id,
            'user_id' => $lawyer->id,
            'role' => 'lawyer',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson($baseEndpoint.'/session')
            ->assertOk()
            ->assertJsonPath('data.status', 'ringing')
            ->assertJsonPath('data.public_id', $sessionPublicId);

        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/answer', ['sdp' => 'v=0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'connected')
            ->assertJsonPath('data.public_id', $sessionPublicId);
        $this->assertNotNull($session->fresh()->connected_at);
        $this->assertNotNull($session->fresh()->started_at);
        $this->assertNotNull(CallParticipant::query()
            ->where('call_session_id', $session->id)
            ->where('user_id', $customer->id)
            ->value('joined_at'));

        $this->actingAs($lawyer, 'sanctum')
            ->postJson($baseEndpoint.'/ice-candidates', [
                'candidate' => ['candidate' => 'candidate:'.Str::lower(Str::random(8))],
            ])
            ->assertAccepted()
            ->assertJsonPath('success', true);

        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/end')
            ->assertOk()
            ->assertJsonPath('data.status', 'ended')
            ->assertJsonPath('data.public_id', $sessionPublicId);
        $this->assertNotNull($session->fresh()->ended_at);
        $this->assertNotNull($session->fresh()->duration_seconds);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson($baseEndpoint.'/session')
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_missed_start_reassigns_automatic_booking_and_keeps_selected_lawyer(): void
    {
        $service = app(\App\Services\ConsultationService::class);
        foreach ([false, true] as $selected) {
            [, , $consultation, $profile] = $this->consultationWithParticipants('accepted');
            $consultation->update([
                'mode' => 'instant',
                'accepted_at' => now()->subMinutes(2),
                'metadata' => [
                    'callback_pending' => true,
                    'callback_due_at' => now()->subSeconds(5)->toIso8601String(),
                    'preferred_lawyer_profile_id' => $selected ? $profile->id : null,
                ],
            ]);
            $service->addBusySlot($consultation);
            $service->reassignMissedCallbacks();

            $consultation->refresh();
            if ($selected) {
                $this->assertSame('accepted', $consultation->status);
                $this->assertSame($profile->id, $consultation->lawyer_profile_id);
                $this->assertNotNull($consultation->metadata['missed_at']);
            } else {
                $this->assertSame('awaiting_assignment', $consultation->status);
                $this->assertNull($consultation->lawyer_profile_id);
                $this->assertSame($profile->id, $consultation->metadata['callback_previous_lawyer']);
                $this->assertDatabaseMissing('lawyer_busy_slots', ['consultation_id' => $consultation->id]);
            }
        }
    }

    public function test_call_billing_starts_at_answer_and_excludes_ringing_time(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $baseEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/call';
        $invitedAt = now();

        $sessionPublicId = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson($baseEndpoint.'/invite', ['sdp' => 'v=0', 'mode' => 'video'])
            ->assertCreated()
            ->json('data.public_id');

        $this->travelTo($invitedAt->copy()->addSeconds(45));
        $answeredAt = now();
        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/answer', ['sdp' => 'v=0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'connected');

        $this->travelTo($invitedAt->copy()->addSeconds(135));
        $endedAt = now();
        $this->actingAs($lawyer, 'sanctum')
            ->postJson($baseEndpoint.'/end')
            ->assertOk()
            ->assertJsonPath('data.status', 'ended');

        $session = CallSession::query()->where('public_id', $sessionPublicId)->firstOrFail();
        $connectedSeconds = (int) $answeredAt->diffInSeconds($endedAt);
        $ringingSeconds = (int) $invitedAt->diffInSeconds($answeredAt);
        $billedSeconds = (int) $session->duration_seconds;

        $this->assertTrue($session->started_at->equalTo($answeredAt));
        $this->assertTrue($session->connected_at->equalTo($answeredAt));
        $this->assertSame(45, $ringingSeconds);
        $this->assertSame(90, $connectedSeconds);
        $this->assertSame($connectedSeconds, $billedSeconds);
        $this->assertGreaterThan(0, $billedSeconds);
        $this->assertLessThan($ringingSeconds + $connectedSeconds, $billedSeconds);
    }

    public function test_terminal_consultation_guards_all_call_actions(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('completed');
        $session = $this->createRingingSession($consultation, $customer, $lawyer);
        $baseEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/call';

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson($baseEndpoint.'/invite', ['sdp' => 'v=0', 'mode' => 'video'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONSULTATION_CLOSED');

        $this->actingAs($customer, 'sanctum')
            ->getJson($baseEndpoint.'/credentials')
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONSULTATION_CLOSED');

        foreach ([
            [$customer, '/answer', ['status' => 'connected']],
            [$lawyer, '/ice-candidates', ['success' => true]],
            [$customer, '/end', ['status' => 'ended']],
        ] as [$actor, $action, $unexpectedJson]) {
            $response = $this->actingAs($actor, 'sanctum')
                ->postJson($baseEndpoint.$action, [
                    'sdp' => 'v=0',
                    'candidate' => ['candidate' => 'candidate:terminal'],
                ])
                ->assertConflict()
                ->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'CONSULTATION_CLOSED');

            foreach ($unexpectedJson as $key => $value) {
                $this->assertNotSame($value, $response->json('data.'.$key));
            }
        }

        $this->assertSame('ringing', $session->fresh()->status);
        $this->assertNull($session->fresh()->duration_seconds);
    }

    public function test_connected_call_cannot_be_answered_twice(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $session = $this->createRingingSession($consultation, $customer, $lawyer);
        $baseEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/call';

        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/answer', ['sdp' => 'v=0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'connected');

        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/answer', ['sdp' => "v=0\ns=second answer"])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CALL_NOT_ALLOWED');

        $this->actingAs($customer, 'sanctum')
            ->postJson($baseEndpoint.'/end')
            ->assertOk()
            ->assertJsonPath('data.status', 'ended');

        foreach (['/ice-candidates', '/end'] as $action) {
            $this->actingAs($lawyer, 'sanctum')
                ->postJson($baseEndpoint.$action, [
                    'candidate' => ['candidate' => 'candidate:after-end'],
                ])
                ->assertConflict()
                ->assertJsonPath('error.code', 'CALL_NOT_ALLOWED');
        }

        $this->assertSame('ended', $session->fresh()->status);
    }

    public function test_reconnect_keeps_the_original_connection_time(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $path = '/api/v1/consultations/'.$consultation->public_id.'/call';
        $first = $this->actingAs($lawyer, 'sanctum')->withHeaders($this->idempotencyHeader())
            ->postJson($path.'/invite', ['sdp' => 'v=0', 'mode' => 'video'])->assertCreated();
        $connectedAt = $this->actingAs($customer, 'sanctum')
            ->postJson($path.'/answer', ['sdp' => "v=0\ns=initial answer"])
            ->assertOk()->json('data.connected_at');
        $this->travel(20)->seconds();

        $this->actingAs($lawyer, 'sanctum')->withHeaders($this->idempotencyHeader())
            ->postJson($path.'/invite', ['sdp' => "v=0\ns=reconnect offer", 'mode' => 'video'])
            ->assertCreated()->assertJsonPath('data.public_id', $first->json('data.public_id'));
        $this->actingAs($customer, 'sanctum')
            ->postJson($path.'/answer', ['sdp' => "v=0\ns=reconnect answer"])
            ->assertOk()->assertJsonPath('data.connected_at', $connectedAt);
    }

    public function test_reconnect_and_media_state_endpoints_are_not_exposed_gap(): void
    {
        [$customer, , $consultation] = $this->consultationWithParticipants('accepted');
        $baseEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/call';

        foreach (['reconnect', 'mute', 'unmute', 'video-off', 'video-on'] as $action) {
            $this->actingAs($customer, 'sanctum')
                ->postJson($baseEndpoint.'/'.$action)
                ->assertNotFound()
                ->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'NOT_FOUND');
        }
    }

    public function test_turn_credentials_expire_after_configured_ttl(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $session = $this->createRingingSession($consultation, $customer, $lawyer);
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';
        $issuedAt = now();

        $first = $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.room_name', $session->room_name)
            ->assertJsonPath('data.expires_at', $issuedAt->copy()->addSeconds(60)->toIso8601String())
            ->json('data');

        [$firstExpiry, $subjectUserId] = explode(':', $first['ice_servers'][0]['username'], 2);
        $this->assertSame((string) $issuedAt->copy()->addSeconds(60)->getTimestamp(), $firstExpiry);
        $this->assertSame((string) $customer->id, $subjectUserId);

        $this->travelTo($issuedAt->copy()->addSeconds(61));
        $this->assertGreaterThan((int) $firstExpiry, now()->getTimestamp());

        $second = $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->json('data');
        [$secondExpiry] = explode(':', $second['ice_servers'][0]['username'], 2);

        $this->assertGreaterThan((int) $firstExpiry, (int) $secondExpiry);
        $this->assertTrue(Carbon::parse($second['expires_at'])->greaterThan(Carbon::parse($first['expires_at'])));
    }

    /**
     * @return array{0: User, 1: User, 2: Consultation, 3: LawyerProfile}
     */
    private function consultationWithParticipants(string $status): array
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => $status,
            'expected_duration_minutes' => $type->initial_minutes,
            'billed_minutes' => $type->initial_minutes,
            'price_snapshot' => [],
            'tax_snapshot' => [],
            'commission_snapshot' => [],
            'total_minor' => 10_000,
            'currency' => 'INR',
        ]);

        return [$customer, $lawyer, $consultation, $profile];
    }

    private function createRingingSession(Consultation $consultation, User $customer, User $lawyer): CallSession
    {
        $session = CallSession::query()->create([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => $consultation->id,
            'attempt_no' => 1,
            'provider' => 'webrtc',
            'room_name' => 'consultation-'.$consultation->public_id.'-'.Str::lower(Str::random(6)),
            'status' => 'ringing',
            'started_at' => now(),
        ]);

        foreach ([[$customer, 'customer'], [$lawyer, 'lawyer']] as [$user, $role]) {
            CallParticipant::query()->create([
                'call_session_id' => $session->id,
                'user_id' => $user->id,
                'role' => $role,
            ]);
        }

        return $session;
    }
}
