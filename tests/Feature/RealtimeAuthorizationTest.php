<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\Consultation;
use App\Models\ConsultationMessage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class RealtimeAuthorizationTest extends TestCase
{
    /** @var array<string, array{env: mixed, server: mixed, putenv: string|false}>|null */
    private static ?array $originalEnvironment = null;

    public function createApplication()
    {
        $values = [
            'BROADCAST_CONNECTION' => 'reverb',
            'REVERB_APP_KEY' => 'test-key',
            'REVERB_APP_SECRET' => 'test-secret',
            'REVERB_APP_ID' => 'test-app',
            'REVERB_HOST' => '127.0.0.1',
            'REVERB_PORT' => '8080',
            'REVERB_SCHEME' => 'http',
        ];

        if (self::$originalEnvironment === null) {
            self::$originalEnvironment = [];

            foreach ($values as $name => $value) {
                self::$originalEnvironment[$name] = [
                    'env' => $_ENV[$name] ?? null,
                    'server' => $_SERVER[$name] ?? null,
                    'putenv' => getenv($name),
                ];
            }
        }

        foreach ($values as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }

        return parent::createApplication();
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$originalEnvironment ?? [] as $name => $original) {
            if ($original['env'] === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $original['env'];
            }

            if ($original['server'] === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $original['server'];
            }

            if ($original['putenv'] === false) {
                putenv($name);
            } else {
                putenv($name.'='.$original['putenv']);
            }
        }

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['broadcasting.default' => 'null']);

        config([
            'webrtc.turn_secret' => 'realtime-test-turn-secret',
        ]);
    }

    public function test_non_participant_cannot_read_or_send_consultation_messages(): void
    {
        [, , $consultation] = $this->consultationWithParticipants('accepted');
        $outsider = $this->userWithRoles(['customer']);
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/messages';

        $this->actingAs($outsider, 'sanctum')
            ->getJson($endpoint)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($outsider, 'sanctum')
            ->postJson($endpoint, ['body' => 'I should not be able to send this.'])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('consultation_messages', 0);
    }

    public function test_non_participant_cannot_mark_another_users_message_read(): void
    {
        [$customer, , $consultation] = $this->consultationWithParticipants('accepted');
        $outsider = $this->userWithRoles(['customer']);

        $messageId = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Private message for the assigned lawyer.',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($outsider, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages/'.$messageId.'/read')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('consultation_messages', [
            'id' => $messageId,
            'is_read' => false,
        ]);
    }

    public function test_non_participant_cannot_fetch_call_credentials(): void
    {
        [, , $consultation] = $this->consultationWithParticipants('accepted');
        $outsider = $this->userWithRoles(['lawyer']);

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/call/credentials')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_staff_and_finance_cannot_authorize_assigned_customer_or_lawyer_channels(): void
    {
        $this->useReverbBroadcaster();

        [$customer, $lawyer, $consultation, $profile] = $this->consultationWithParticipants('accepted');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/broadcasting/authorize', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-customer.'.$customer->id,
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/broadcasting/authorize', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-lawyer.'.$profile->id,
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        foreach (['staff', 'finance'] as $role) {
            $privilegedUser = $this->userWithRoles([$role]);

            foreach ([
                'private-customer.'.$customer->id,
                'private-lawyer.'.$profile->id,
            ] as $channelName) {
                $this->actingAs($privilegedUser, 'sanctum')
                    ->postJson('/api/v1/broadcasting/authorize', [
                        'socket_id' => '1234.5678',
                        'channel_name' => $channelName,
                    ])
                    ->assertForbidden();
            }
        }

        $this->assertNotNull($consultation->fresh());
    }

    public function test_only_consultation_parties_can_authorize_consultation_channel(): void
    {
        $this->useReverbBroadcaster();

        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $outsider = $this->userWithRoles(['customer']);
        $channelName = 'private-consultation.'.$consultation->id;

        foreach ([$customer, $lawyer] as $party) {
            $this->actingAs($party, 'sanctum')
                ->postJson('/api/v1/broadcasting/authorize', [
                    'socket_id' => '1234.5678',
                    'channel_name' => $channelName,
                ])
                ->assertOk()
                ->assertJsonStructure(['auth']);
        }

        foreach ([$outsider, ...array_map(fn (string $role): User => $this->userWithRoles([$role]), ['staff', 'finance'])] as $nonParty) {
            $this->actingAs($nonParty, 'sanctum')
                ->postJson('/api/v1/broadcasting/authorize', [
                    'socket_id' => '1234.5678',
                    'channel_name' => $channelName,
                ])
                ->assertForbidden();
        }
    }

    public function test_recording_requires_both_explicit_consents_even_when_config_enables_it(): void
    {
        config(['webrtc.recording_enabled' => true]);

        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/invite')
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing');

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false);

        $customerConsent = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/consent')
            ->assertOk()
            ->assertJsonPath('data.user_id', $customer->id)
            ->json('data.recording_consented_at');
        $this->assertNotNull($customerConsent);

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false);

        $lawyerConsent = $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/consent')
            ->assertOk()
            ->assertJsonPath('data.user_id', $lawyer->id)
            ->json('data.recording_consented_at');
        $this->assertNotNull($lawyerConsent);

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', true)
            ->assertJsonPath('data.can_record', false);
    }

    public function test_recording_still_requires_both_consents_when_consent_requirement_is_disabled(): void
    {
        config([
            'webrtc.recording_enabled' => true,
            'webrtc.recording_requires_consent' => false,
        ]);

        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/call/credentials';

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/invite')
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/consent')
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', false);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/consent')
            ->assertOk();

        $this->actingAs($customer, 'sanctum')
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonPath('data.recording_enabled', true);
    }

    public function test_duplicate_message_broadcast_events_do_not_create_duplicate_rows(): void
    {
        Event::fake([MessageSent::class]);

        [$customer, , $consultation] = $this->consultationWithParticipants('accepted');

        $messageId = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Message delivered exactly once.',
            ])
            ->assertCreated()
            ->json('data.id');

        foreach ([1, 2] as $delivery) {
            event(new MessageSent($consultation->id, [
                'message_id' => $messageId,
                'consultation_public_id' => $consultation->public_id,
                'sender_type' => 'customer',
                'sender_user_id' => $customer->id,
                'body' => 'Message delivered exactly once.',
                'delivery' => $delivery,
            ]));
        }

        $this->assertDatabaseCount('consultation_messages', 1);
        $this->assertSame(
            1,
            ConsultationMessage::query()->where('consultation_id', $consultation->id)->count(),
        );
        Event::assertDispatchedTimes(MessageSent::class, 3);
    }

    private function useReverbBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
        ]);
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
}
