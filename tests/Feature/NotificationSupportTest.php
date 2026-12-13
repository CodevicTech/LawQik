<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\NotificationService;
use Tests\TestCase;

class NotificationSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_notifications_respect_preferences_and_can_be_marked_read(): void
    {
        $user = $this->userWithRoles(['customer']);
        $notificationService = $this->app->make(NotificationService::class);

        $notificationService->notify($user, 'consultation.accepted', 'Consultation accepted', 'Your lawyer accepted.');
        $notificationService->notify($user, 'offer.received', 'New offer', 'A lawyer sent an offer.');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.data.0.status', 'sent');

        $notification = Notification::query()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.status', 'read')
            ->assertJsonPath('data.read_at', fn ($value) => $value !== null);

        $this->assertSame('read', $notification->fresh()->status);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $this->assertSame(0, Notification::query()->where('user_id', $user->id)->where('status', '!=', 'read')->count());

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/notification-preferences', [
                'preferences' => [
                    ['event_type' => 'payment.captured', 'channel' => 'in_app', 'is_enabled' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.event_type', 'payment.captured')
            ->assertJsonPath('data.0.is_enabled', false);

        $this->assertNull($notificationService->notify($user, 'payment.captured', 'Payment captured', 'Payment received.'));
        $this->assertDatabaseCount('notifications', 2);

        $notificationService->notify($user, 'payment.captured', 'Payment captured', 'Payment received.', [], 'email');
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_ticket_replies_assignment_and_closure_are_access_controlled(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $otherCustomer = $this->userWithRoles(['customer']);
        $staff = $this->userWithRoles(['staff']);
        $key = $this->idempotencyHeader();

        $ticketResponse = $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/tickets', [
                'subject' => 'Refund not received',
                'category' => 'billing',
                'priority' => 'high',
                'body' => 'My refund has not arrived after seven days.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.subject', 'Refund not received')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'high');

        $publicId = $ticketResponse->json('data.public_id');

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($key)
            ->postJson('/api/v1/tickets', [
                'subject' => 'Refund not received',
                'category' => 'billing',
                'priority' => 'high',
                'body' => 'My refund has not arrived after seven days.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.public_id', $publicId);

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('ticket_messages', 1);

        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/tickets/'.$publicId)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/messages', [
                'body' => 'This is an internal note.',
                'is_internal' => true,
            ])
            ->assertForbidden();

        $ticket = Ticket::query()->where('public_id', $publicId)->firstOrFail();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/assign', ['assignee_id' => $staff->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/messages', [
                'body' => 'We are reviewing the payment gateway logs.',
                'is_internal' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/messages', [
                'body' => 'I can provide the payment reference.',
            ])
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/tickets/'.$publicId)
            ->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.0.from_requester', true)
            ->assertJsonPath('data.messages.1.body', 'I can provide the payment reference.');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/tickets')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/close')
            ->assertForbidden();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/tickets/'.$publicId.'/close')
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertDatabaseCount('ticket_messages', 3);
    }

    public function test_dispute_can_be_opened_by_participant_and_resolved_by_admin(): void
    {
        [$customer, $consultation] = $this->createConsultation();
        $outsider = $this->userWithRoles(['customer']);
        $admin = $this->userWithRoles(['admin']);

        $disputeResponse = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/disputes', [
                'consultation_id' => $consultation->id,
                'reason' => 'The advice was unrelated to my question.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.reason', 'The advice was unrelated to my question.');

        $this->assertSame('disputed', $consultation->fresh()->status);

        $publicId = $disputeResponse->json('data.public_id');
        $dispute = Dispute::query()->where('public_id', $publicId)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/disputes', [
                'consultation_id' => $consultation->id,
                'reason' => 'Duplicate dispute.',
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONFLICT');

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/disputes/'.$publicId)
            ->assertForbidden();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/disputes/'.$publicId)
            ->assertOk()
            ->assertJsonPath('data.public_id', $publicId);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/disputes/'.$publicId.'/resolve', [
                'decision' => 'resolve',
                'resolution' => ['note' => 'Refund issued to customer.'],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolution.note', 'Refund issued to customer.');

        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->assertSame('completed', $consultation->fresh()->status);
    }

    /**
     * @return array{0: User, 1: Consultation}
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

        return [$customer, Consultation::query()->where('public_id', $response->json('data.public_id'))->firstOrFail()];
    }
}
