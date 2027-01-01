<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\CancellationPolicy;
use App\Models\Consultation;
use App\Models\ConsultationOffer;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AssignmentSettingsService;
use App\Services\ConsultationService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssignmentEngineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_paid_instant_request_stays_pending_after_the_old_attempt_limit(): void
    {
        $this->configureAssignment('max_attempts', 1);
        $customer = $this->userWithRoles(['customer']);
        ['lawyer' => $lawyer, 'subcategory' => $subcategory] = $this->eligibleLawyer();

        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $this->assertSame('offer_sent', $consultation->status);
        $this->assertSame(1, (int) $consultation->assignment_attempts);

        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$offer->id.'/reject')
            ->assertOk();

        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $this->assertSame(1, ConsultationOffer::query()->where('consultation_id', $consultation->id)->count());
        $this->assertDatabaseMissing('consultation_events', [
            'consultation_id' => $consultation->id,
            'event_type' => 'assignment_failed',
            'to_status' => 'assignment_failed',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'consultation.assignment_failed',
        ]);
    }

    public function test_accept_retry_returns_the_existing_booking_and_taken_offer_returns_conflict(): void
    {
        $customer = $this->userWithRoles(['customer']);
        ['lawyer' => $lawyer, 'subcategory' => $subcategory] = $this->eligibleLawyer();
        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $offer = $consultation->offers()->firstOrFail();
        $other = $this->userWithRoles(['lawyer']);
        $otherProfile = $this->lawyerProfile($other);
        $previous = $consultation->offers()->create([
            'lawyer_profile_id' => $otherProfile->id,
            'attempt_no' => 2,
            'status' => 'expired',
            'offered_at' => now()->subMinute(),
            'expires_at' => now()->subSecond(),
        ]);
        $url = '/api/v1/consultations/'.$consultation->public_id.'/offers/';
        $this->actingAs($lawyer, 'sanctum')->postJson($url.$offer->id.'/accept')->assertOk();
        $this->postJson($url.$offer->id.'/accept')->assertOk()
            ->assertJsonPath('data.consultation.status', 'accepted');
        $previous->update(['expires_at' => now()->addSeconds(15)]);
        $this->actingAs($other, 'sanctum')->postJson($url.$previous->id.'/accept')
            ->assertConflict()->assertJsonPath('error.code', 'OFFER_TAKEN');
        $this->assertSame(1, $consultation->offers()->where('status', 'accepted')->count());
    }

    public function test_lawyer_is_never_offered_the_same_consultation_twice(): void
    {
        $customer = $this->userWithRoles(['customer']);
        ['lawyer' => $firstLawyer, 'subcategory' => $subcategory] = $this->eligibleLawyer();
        ['lawyer' => $secondLawyer] = $this->eligibleLawyer($subcategory);

        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $firstOffer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $firstOwner = $firstOffer->lawyer_profile_id === $firstLawyer->lawyerProfile->id ? $firstLawyer : $secondLawyer;

        $this->actingAs($firstOwner, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$firstOffer->id.'/reject')
            ->assertOk();

        $secondOffer = ConsultationOffer::query()
            ->where('consultation_id', $consultation->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertNotSame($firstOffer->lawyer_profile_id, $secondOffer->lawyer_profile_id);
        $secondOwner = $secondOffer->lawyer_profile_id === $firstLawyer->lawyerProfile->id ? $firstLawyer : $secondLawyer;

        $this->actingAs($secondOwner, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/offers/'.$secondOffer->id.'/reject')
            ->assertOk();

        $this->assertSame(2, ConsultationOffer::query()->where('consultation_id', $consultation->id)->count());
        $this->assertSame(2, ConsultationOffer::query()
            ->where('consultation_id', $consultation->id)
            ->distinct('lawyer_profile_id')
            ->count('lawyer_profile_id'));
        $this->assertSame(2, DB::table('consultation_excluded_lawyers')
            ->where('consultation_id', $consultation->id)
            ->count());
    }

    public function test_due_offers_expire_and_are_not_resent_to_the_same_lawyer(): void
    {
        $this->configureAssignment('lawyer_response_timeout_seconds', 1);
        $this->configureAssignment('auto_reassign_enabled', false);

        $customer = $this->userWithRoles(['customer']);
        ['profile' => $profile, 'subcategory' => $subcategory] = $this->eligibleLawyer();

        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $offer = ConsultationOffer::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertSame($profile->id, $offer->lawyer_profile_id);

        DB::table('consultation_offers')
            ->where('id', $offer->id)
            ->update(['expires_at' => now()->subSecond()]);

        $this->assertSame(1, app(ConsultationService::class)->expireDueOffers());
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame('awaiting_assignment', $consultation->fresh()->status);
        $this->assertDatabaseHas('consultation_excluded_lawyers', [
            'consultation_id' => $consultation->id,
            'lawyer_profile_id' => $profile->id,
            'reason' => 'timeout',
        ]);
        $this->assertDatabaseHas('consultation_events', [
            'consultation_id' => $consultation->id,
            'event_type' => 'offer_expired',
        ]);
    }

    public function test_lawyers_that_disable_auto_assignment_are_skipped(): void
    {
        $customer = $this->userWithRoles(['customer']);
        ['profile' => $profile, 'subcategory' => $subcategory] = $this->eligibleLawyer();
        $profile->presence()->update(['auto_assign_enabled' => false]);

        $consultation = $this->paidInstantConsultation($customer, $subcategory);

        $this->assertSame('awaiting_assignment', $consultation->status);
        $this->assertSame(0, ConsultationOffer::query()->where('consultation_id', $consultation->id)->count());
    }

    public function test_lawyer_with_overlapping_busy_slot_is_excluded(): void
    {
        $customer = $this->userWithRoles(['customer']);
        ['profile' => $profile, 'subcategory' => $subcategory] = $this->eligibleLawyer();
        $start = now()->subMinute();
        $end = now()->addHour();

        DB::table('lawyer_busy_slots')->insert([
            'lawyer_profile_id' => $profile->id,
            'reason' => 'break',
            'during' => DB::raw("tstzrange('".$start->toIso8601String()."', '".$end->toIso8601String()."', '[)')"),
            'created_at' => now(),
        ]);

        $consultation = $this->paidInstantConsultation($customer, $subcategory);

        $this->assertSame('awaiting_assignment', $consultation->status);
        $this->assertSame(0, ConsultationOffer::query()->where('consultation_id', $consultation->id)->count());
    }

    public function test_concurrent_dispatch_creates_only_one_offer(): void
    {
        Bus::fake();

        $customer = $this->userWithRoles(['customer']);
        ['subcategory' => $subcategory] = $this->eligibleLawyer();
        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $this->assertSame('awaiting_assignment', $consultation->status);

        $service = app(ConsultationService::class);
        $this->assertNotNull($service->assignNext($consultation));

        try {
            $service->assignNext($consultation);
            $this->fail('A second concurrent assignment should have been rejected.');
        } catch (ApiException $exception) {
            $this->assertSame('ASSIGNMENT_STALE', $exception->errorCode);
        }

        $this->assertSame(1, ConsultationOffer::query()->where('consultation_id', $consultation->id)->count());
        $this->assertSame(1, (int) $consultation->fresh()->assignment_attempts);
    }

    public function test_partial_refund_preserves_the_real_consultation_status(): void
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
        ['subcategory' => $subcategory] = $this->eligibleLawyer();
        $consultation = $this->paidInstantConsultation($customer, $subcategory);
        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $expectedRefund = max(0, (int) round($payment->total_minor * 5000 / 10000) - 100);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/cancel', [
                'reason_code' => 'changed_mind',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('cancelled', $consultation->fresh()->status);
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'payment_id' => $payment->id,
            'amount_minor' => $expectedRefund,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('consultation_cancellations', [
            'consultation_id' => $consultation->id,
            'fee_minor' => 100,
            'refund_minor' => $expectedRefund,
        ]);
    }

    private function configureAssignment(string $key, mixed $value): void
    {
        config(['consultation.assignment.'.$key => $value]);
        SystemSetting::query()->updateOrCreate(
            ['key' => 'assignment.'.$key],
            ['value' => $value, 'description' => 'Test override'],
        );
        $this->app->forgetInstance(AssignmentSettingsService::class);
        $this->app->forgetInstance(ConsultationService::class);
    }

    /**
     * @return array{lawyer: User, profile: LawyerProfile, subcategory: ExpertiseSubcategory}
     */
    private function eligibleLawyer(?ExpertiseSubcategory $subcategory = null): array
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $this->onlinePresence($profile);
        $subcategory = $this->expertiseFor($profile, $subcategory);

        return ['lawyer' => $lawyer, 'profile' => $profile, 'subcategory' => $subcategory];
    }

    private function paidInstantConsultation(User $customer, ExpertiseSubcategory $subcategory): Consultation
    {
        $created = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/instant', [
                'consultation_type_code' => 'chat',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertCreated();

        $consultation = Consultation::query()->where('public_id', $created->json('data.public_id'))->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/'.$payment->public_id.'/verify', [
                'provider_payment_id' => 'pay_'.Str::lower(Str::random(10)),
            ])
            ->assertOk();

        return $consultation->fresh();
    }
}
