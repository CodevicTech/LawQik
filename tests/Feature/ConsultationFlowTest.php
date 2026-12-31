<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CancellationPolicy;
use App\Models\Consultation;
use App\Models\ConsultationOffer;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerExpertise;
use App\Models\LawyerProfile;
use App\Models\LawyerWallet;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\ConsultationService;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsultationFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_appointment_flow_from_payment_through_review_and_invoice(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
                'notes' => 'Please review my tenancy agreement.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.mode', 'appointment')
            ->assertJsonPath('data.lawyer_profile_id', $profile->id);

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $payment = $this->payForConsultation($customer, $consultation);

        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $offer = ConsultationOffer::where('consultation_id', $consultation->id)->where('lawyer_profile_id', $profile->id)->firstOrFail();
        app(ConsultationService::class)->respondOffer($lawyer, $consultation->fresh(), $offer, 'accept', null);
        $this->assertSame('accepted', $consultation->fresh()->status);
        $this->assertNotNull($consultation->fresh()->accepted_at);
        $this->assertDatabaseCount('lawyer_busy_slots', 1);
        $this->assertDatabaseHas('invoices', [
            'consultation_id' => $consultation->id,
            'invoice_type' => 'customer',
            'subject_user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/invoice')
            ->assertOk()
            ->assertJsonPath('data.amount_minor', $payment->amount_minor)
            ->assertJsonPath('data.tax_minor', $payment->tax_minor);

        $this->travelTo($consultation->scheduled_at);
        $session = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/invite', ['sdp' => 'v=0', 'mode' => 'video'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ringing')
            ->json('data.public_id');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/answer', ['sdp' => 'v=0'])
            ->assertOk()
            ->assertJsonPath('data.status', 'connected');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/consent')
            ->assertOk();

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/ice-candidates', [
                'candidate' => ['candidate' => 'candidate:1'],
            ])
            ->assertAccepted()
            ->assertJsonPath('success', true);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/call/end')
            ->assertOk()
            ->assertJsonPath('data.status', 'ended');

        $this->assertNotNull($session);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/start')
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'I uploaded the agreement yesterday.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'customer')
            ->assertJsonPath('data.is_read', false);

        $messageId = $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonFragment(['body' => 'Please review my tenancy agreement.'])
            ->json('data.data.0.id');

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages/'.$messageId.'/read')
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/notes', [
                'note' => 'The landlord cannot keep the full deposit.',
                'is_private' => true,
            ])
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/notes')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/notes')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/end')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.lawyer_payout_minor', $consultation->lawyer_payout_minor);

        $wallet = LawyerWallet::query()->where('lawyer_profile_id', $profile->id)->firstOrFail();
        $this->assertSame((int) $consultation->lawyer_payout_minor, (int) $wallet->available_minor);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/review', [
                'rating' => 5,
                'comment' => 'Very helpful and timely advice.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('consultation_reviews', [
            'consultation_id' => $consultation->id,
            'lawyer_profile_id' => $profile->id,
            'rating' => 5,
            'status' => 'pending',
        ]);
    }

    public function test_appointment_creation_rejects_an_overlapping_slot(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $secondCustomer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);
        $scheduledAt = now()->addDays(2)->setTime(10, 0)->toIso8601String();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => $scheduledAt,
            ])
            ->assertCreated();

        $this->actingAs($secondCustomer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => $scheduledAt,
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'APPOINTMENT_SLOT_UNAVAILABLE');
    }

    public function test_instant_consultation_matches_lawyer_and_accepts_offer(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'instant')
            ->assertJsonPath('data.status', 'pending_payment');

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $consultation);

        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertSame($profile->id, $offer->lawyer_profile_id);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/offers')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.id', $offer->id)
            ->assertJsonPath('data.data.0.consultation.public_id', $consultation->public_id)
            ->assertJsonPath('data.data.0.consultation.type.code', 'chat');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/customer/assignment-status/'.$consultation->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'offer_sent')
            ->assertJsonPath('data.assignment_attempts', 1)
            ->assertJsonPath('data.latest_offer.id', $offer->id);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.consultation.status', 'accepted')
            ->assertJsonPath('data.offer.status', 'accepted');

        $this->assertSame($profile->id, (int) $consultation->fresh()->lawyer_profile_id);
        $this->assertDatabaseHas('lawyer_presence', [
            'lawyer_profile_id' => $profile->id,
            'current_load' => 1,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.status', 'accepted');

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/end')
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONSULTATION_NOT_ACTIVE');
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['choose'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['automatic'])]
    public function test_declined_direct_offer_can_be_reassigned_without_new_payment(string $choice): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $first = $this->lawyerProfile($lawyer);
        $second = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $subcategory = $this->expertiseFor($first);
        $this->expertiseFor($second, $subcategory);
        $this->onlinePresence($first);
        $this->onlinePresence($second);
        $created = $this->actingAs($customer, 'sanctum')->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'preferred_lawyer_profile_id' => $first->id,
                'subcategory_id' => $subcategory->id,
            ])->assertCreated();
        $order = Consultation::where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $order);
        $offer = $order->offers()->firstOrFail();
        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$order->public_id.'/offers/'.$offer->id.'/reject')->assertOk();
        $path = '/api/v1/customer/assignment-status/'.$order->public_id;
        $this->actingAs($customer, 'sanctum')->getJson($path.'?alternatives=1')
            ->assertOk()->assertJsonPath('data.declined', true)->assertJsonPath('data.alternatives.0.id', $second->id);
        $this->postJson($path, $choice === 'choose' ? ['action' => $choice, 'lawyer_id' => $second->id] : ['action' => $choice])->assertOk();
        $this->assertSame($second->id, $order->offers()->where('status', 'offered')->firstOrFail()->lawyer_profile_id);
        $this->assertSame(1, $order->payments()->count());
    }

    public function test_selected_instant_consultation_matches_lawyer_and_accepts_offer(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'preferred_lawyer_profile_id' => $profile->id,
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'instant')
            ->assertJsonPath('data.status', 'pending_payment');

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $profile->presence()->update(['status' => 'offline']);
        $other = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $this->expertiseFor($other, $subcategory);
        $this->onlinePresence($other);
        $this->payForConsultation($customer, $consultation);
        $this->assertSame(0, $consultation->offers()->count());
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/assignment-status/'.$consultation->public_id, ['action' => 'automatic'])
            ->assertConflict();
        $this->travel(15)->minutes();
        $service = app(ConsultationService::class);
        $service->expireStaleAssignments();
        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $profile->presence()->update(['status' => 'online', 'last_seen_at' => now()]);
        $service->retryWaitingAssignments();
        $this->assertSame(1, $consultation->payments()->count());
        $this->travel(2)->minutes();
        $service->expireDueOffers();
        $profile->presence()->update(['last_seen_at' => now()]);

        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertSame($profile->id, $offer->lawyer_profile_id);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/offers')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.id', $offer->id)
            ->assertJsonPath('data.data.0.consultation.public_id', $consultation->public_id)
            ->assertJsonPath('data.data.0.consultation.type.code', 'chat');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/customer/assignment-status/'.$consultation->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'offer_sent')
            ->assertJsonPath('data.assignment_attempts', 1)
            ->assertJsonPath('data.latest_offer.id', $offer->id);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/accept')
            ->assertOk()
            ->assertJsonPath('data.consultation.status', 'accepted')
            ->assertJsonPath('data.offer.status', 'accepted');

        $this->assertSame($profile->id, (int) $consultation->fresh()->lawyer_profile_id);
        $this->assertDatabaseHas('lawyer_presence', [
            'lawyer_profile_id' => $profile->id,
            'current_load' => 1,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.data.0.status', 'accepted');

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/end')
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONSULTATION_NOT_ACTIVE');
    }

    public function test_lawyer_wait_request_can_be_skipped_and_search_continues(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $firstLawyer = $this->userWithRoles(['lawyer']);
        $firstProfile = $this->lawyerProfile($firstLawyer);
        $this->onlinePresence($firstProfile);
        $subcategory = $this->expertiseFor($firstProfile);

        $secondLawyer = $this->userWithRoles(['lawyer']);
        $secondProfile = $this->lawyerProfile($secondLawyer);
        $this->onlinePresence($secondProfile);
        $this->expertiseFor($secondProfile, $subcategory);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $consultation);

        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $owner = $offer->lawyer_profile_id === $firstProfile->id ? $firstLawyer : $secondLawyer;

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/request-wait', [
                'response_note' => 'Finishing another matter.',
            ])
            ->assertOk()
            ->assertJsonPath('data.consultation.status', 'waiting_customer_decision')
            ->assertJsonPath('data.offer.status', 'wait_requested');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/wait-decision', [
                'decision' => 'wait',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'offer_sent');

        $this->assertSame(2, (int) $consultation->fresh()->assignment_attempts);
        $this->assertDatabaseHas('consultation_excluded_lawyers', [
            'consultation_id' => $consultation->id,
            'lawyer_profile_id' => $offer->lawyer_profile_id,
            'reason' => 'wait_skipped',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonFragment(['event_type' => 'consultation.wait_requested']);
    }

    public function test_customer_cannot_view_another_customers_consultation_and_review_is_restricted(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $outsider = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();

        $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/review', [
                'rating' => 5,
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONSULTATION_NOT_COMPLETED');
    }

    public function test_stale_online_presence_is_not_matched_for_instant_consultation(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $presence = $this->onlinePresence($profile);
        $presence->update(['last_seen_at' => now()->subMinutes(10)]);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $consultation);

        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $this->assertNull($consultation->fresh()->expires_at);
        $this->travel(15)->minutes();
        app(ConsultationService::class)->expireStaleAssignments();
        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $this->assertDatabaseCount('consultation_offers', 0);
        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/offers')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 0);
    }

    public function test_lawyer_cannot_accept_an_offer_when_concurrency_limit_is_reached(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $presence = $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $consultation);
        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $presence->update(['status' => 'offline', 'last_seen_at' => now()]);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/accept')
            ->assertConflict()
            ->assertJsonPath('error.code', 'LAWYER_OFFLINE');

        $presence->update([
            'status' => 'online',
            'current_load' => $presence->max_concurrent,
            'last_seen_at' => now(),
        ]);

        $this->assertTrue(AvailabilityService::isFresh($presence->fresh()));
        $this->assertDatabaseHas('lawyer_presence', [
            'lawyer_profile_id' => $profile->id,
            'status' => 'online',
            'current_load' => $presence->max_concurrent,
        ]);

        $this->actingAs($lawyer->fresh(), 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/accept')
            ->assertConflict()
            ->assertJsonPath('error.code', 'PRESENCE_LOAD_FULL');

        $this->assertSame('offer_sent', $consultation->fresh()->status);
        $this->assertSame('offered', $offer->fresh()->status);
    }

    public function test_instant_modes_and_pause_are_independent_of_personal_hours(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-04 10:00', 'Asia/Kolkata')->utc());
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $hours = ['slots' => [[
            'day_of_week' => 1, 'start_time' => '09:30', 'end_time' => '11:00', 'timezone' => 'Asia/Kolkata',
        ]], 'instant_modes' => ['video']];
        $this->actingAs($lawyer, 'sanctum')->putJson('/api/v1/lawyer/availability', $hours + ['accepts_instant' => true])->assertOk();
        $availability = app(\App\Services\AvailabilityService::class);
        $fresh = $profile->fresh(['presence']);
        $this->assertTrue($availability->canReceiveInstant($fresh, 'video'));
        $this->assertFalse($availability->canReceiveInstant($fresh, 'voice'));
        $this->assertSame($profile->consultation_modes, $fresh->consultation_modes);
        $this->putJson('/api/v1/lawyer/availability', $hours + ['accepts_instant' => false])->assertOk();
        $this->assertFalse($availability->canReceiveInstant($profile->fresh(['presence']), 'video'));
        $this->travel(2)->hours();
        $profile->presence()->update(['last_seen_at' => now()]);
        $profile->refresh()->update(['accepts_instant' => true]);
        $this->assertTrue($availability->canReceiveInstant($profile->fresh(['presence']), 'video'));
    }

    public function test_personal_booking_reserves_only_the_overlapping_instant_window(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $profile = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $this->onlinePresence($profile);
        $sub = $this->expertiseFor($profile);
        $created = $this->actingAs($customer, 'sanctum')->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id, 'consultation_type_code' => 'video',
                'subcategory_id' => $sub->id, 'scheduled_at' => now()->addMinutes(20)->toIso8601String(),
                'duration_minutes' => 30,
            ])->assertCreated();
        $order = Consultation::where('public_id', $created->json('data.public_id'))->firstOrFail();
        $availability = app(\App\Services\AvailabilityService::class);
        $fresh = $profile->fresh(['presence']);
        $this->assertTrue($availability->canReceiveInstant($fresh, 'chat', 15));
        $this->assertFalse($availability->canReceiveInstant($fresh, 'chat', 30));
        $this->payForConsultation($customer, $order);
        $this->assertFalse($availability->canReceiveInstant($fresh, 'video', 45));
        $this->assertSame('offer_sent', $order->fresh()->status);
        $this->travel(51)->minutes();
        $profile->presence()->update(['last_seen_at' => now()]);
        $this->assertTrue($availability->canReceiveInstant($profile->fresh(['presence']), 'video', 15));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['reject'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['busy'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['timeout'])]
    public function test_automatic_assignment_keeps_one_offer_and_waits_for_next_lawyer(string $reason): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => 'assignment.max_attempts'],
            ['value' => 1, 'description' => 'Test override'],
        );

        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $this->payForConsultation($customer, $consultation);

        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $service = app(ConsultationService::class);
        if ($reason === 'reject') {
            $this->actingAs($lawyer, 'sanctum')
                ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/reject')
                ->assertOk();
        } else {
            if ($reason === 'busy') {
                $profile->presence()->update(['status' => 'busy']);
            } else {
                $this->travelTo($offer->expires_at->addSecond());
            }
            $service->expireDueOffers();
        }
        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $next = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $this->expertiseFor($next, $subcategory);
        $this->onlinePresence($next);
        $this->actingAs($next->user, 'sanctum')->putJson('/api/v1/lawyer/availability', [
            'accepts_instant' => true, 'instant_modes' => ['voice'], 'slots' => [],
        ])->assertOk();
        $service->retryWaitingAssignments();
        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $this->putJson('/api/v1/lawyer/availability', [
            'accepts_instant' => true, 'instant_modes' => ['chat', 'video'], 'slots' => [],
        ])->assertOk();
        $service->retryWaitingAssignments();
        $service->retryWaitingAssignments();
        $this->assertSame([$next->id], $consultation->offers()->where('status', 'offered')->pluck('lawyer_profile_id')->all());
        $this->assertSame(1, $consultation->payments()->count());
    }

    public function test_cancel_applies_the_cancellation_policy_refund(): void
    {
        CancellationPolicy::query()->create([
            'scope_type' => 'global',
            'scope_id' => null,
            'hours_before' => 0,
            'refund_rate_bps' => 5000,
            'fee_minor' => 100,
            'currency' => 'INR',
            'effective_from' => now()->subDay(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile);

        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();
        $payment = $this->payForConsultation($customer, $consultation);
        $expectedRefund = max(0, (int) round($payment->total_minor * 5000 / 10000) - 100);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/cancel', [
                'reason_code' => 'changed_mind',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('cancelled', $consultation->fresh()->status);
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('consultation_cancellations', [
            'consultation_id' => $consultation->id,
            'refund_minor' => $expectedRefund,
            'fee_minor' => 100,
        ]);
    }

    private function payForConsultation(User $customer, Consultation $consultation): Payment
    {
        $order = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', [
                'consultation_id' => $consultation->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.checkout.type', 'manual');

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_'.Str::lower(Str::random(10)),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        return $payment->fresh();
    }

    protected function expertiseFor(LawyerProfile $profile, ?ExpertiseSubcategory $subcategory = null): ExpertiseSubcategory
    {
        if ($subcategory !== null) {
            LawyerExpertise::query()->create([
                'lawyer_profile_id' => $profile->id,
                'subcategory_id' => $subcategory->id,
                'proficiency_level' => 'expert',
                'experience_years' => 5,
                'is_primary' => true,
            ]);

            return $subcategory;
        }

        return parent::expertiseFor($profile);
    }
}
