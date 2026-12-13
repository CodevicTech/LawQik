<?php

namespace Tests\Feature;

use App\Events\AssignmentStatusUpdated;
use App\Events\CallSignaling;
use App\Events\MessageSent;
use App\Events\OfferReceived;
use Tests\TestCase;

class BroadcastingAuthorizationTest extends TestCase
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
            'REVERB_HOST' => 'localhost',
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
    }

    public function test_lawyer_can_authorize_own_private_channel(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $response = $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/broadcasting/authorize', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-lawyer.'.$profile->id,
            ]);

        $response->assertOk()
            ->assertJsonStructure(['auth']);
        $this->assertStringContainsString(':', $response->json('auth'));
    }

    public function test_bearer_token_can_authorize_own_private_channel(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $token = $lawyer->createToken('broadcast-test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/broadcasting/authorize', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-lawyer.'.$profile->id,
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_lawyer_cannot_authorize_another_lawyers_private_channel(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $otherLawyer = $this->userWithRoles(['lawyer']);
        $otherProfile = $this->lawyerProfile($otherLawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/broadcasting/authorize', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-lawyer.'.$otherProfile->id,
            ])
            ->assertForbidden();
    }

    public function test_channel_authorization_requires_authentication(): void
    {
        $this->postJson('/api/v1/broadcasting/authorize', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-lawyer.1',
        ])->assertUnauthorized();
    }

    public function test_events_broadcast_to_subscribable_private_channel_names(): void
    {
        $this->assertSame('private-lawyer.7', (new OfferReceived(7, []))->broadcastOn()->name);
        $this->assertSame('private-customer.7', (new AssignmentStatusUpdated(7, []))->broadcastOn()->name);
        $this->assertSame('private-consultation.9', (new MessageSent(9, []))->broadcastOn()->name);
        $this->assertSame('private-consultation.9', (new CallSignaling(9, 'offer', []))->broadcastOn()->name);
    }
}
