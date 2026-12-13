<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use Illuminate\Support\Str;

class AdminConsultationOversightTest extends AdminTestCase
{
    public function test_admin_can_monitor_appointments_and_instant_consultations_separately(): void
    {
        $admin = $this->adminUser();
        $appointment = $this->makeConsultation('appointment', 'accepted', 'APT-123');
        $instant = $this->makeConsultation('instant', 'awaiting_assignment', 'INS-456');

        $this->actingAs($admin)
            ->get(route('admin.appointments.index'))
            ->assertOk()
            ->assertSee('APT-123')
            ->assertDontSee('INS-456');

        $this->actingAs($admin)
            ->get(route('admin.instant.index'))
            ->assertOk()
            ->assertSee('Instant consultation monitoring')
            ->assertSee('INS-456')
            ->assertDontSee('APT-123');

        $this->actingAs($admin)
            ->get(route('admin.consultations.index'))
            ->assertOk()
            ->assertSee('APT-123')
            ->assertSee('INS-456');
    }

    public function test_admin_can_view_a_consultation_audit_trail(): void
    {
        $admin = $this->adminUser();
        $consultation = $this->makeConsultation('instant', 'offer_sent', 'INS-789');
        $consultation->events()->create([
            'actor_type' => 'system',
            'actor_id' => $admin->id,
            'event_type' => 'offer_sent',
            'from_status' => 'awaiting_assignment',
            'to_status' => 'offer_sent',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.consultations.show', $consultation))
            ->assertOk()
            ->assertSee('INS-789')
            ->assertSee('Status timeline')
            ->assertSee('offer sent')
            ->assertSee('Lawyer offers');
    }

    public function test_admin_can_reassign_and_extend_a_consultation(): void
    {
        $admin = $this->adminUser();
        $consultation = $this->makeConsultation('appointment', 'accepted', 'APT-321');
        $newLawyerUser = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => 'reassign@example.test']);
        $newLawyer = $this->lawyerProfile($newLawyerUser, ['display_name' => 'Reassigned Counsel']);

        $this->actingAs($admin)
            ->post(route('admin.consultations.reassign', $consultation), ['lawyer_profile_id' => $newLawyer->id])
            ->assertRedirect();

        $this->assertSame($newLawyer->id, $consultation->fresh()->lawyer_profile_id);
        $this->assertSame('accepted', $consultation->fresh()->status);
        $this->assertDatabaseHas('consultation_events', [
            'consultation_id' => $consultation->id,
            'event_type' => 'reassigned',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.consultations.extend', $consultation), ['minutes' => 20])
            ->assertRedirect();

        $this->assertSame(45, $consultation->fresh()->expected_duration_minutes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'consultation.extended', 'subject_id' => $consultation->id]);
    }

    public function test_admin_can_force_cancel_a_consultation(): void
    {
        $admin = $this->adminUser();
        $consultation = $this->makeConsultation('appointment', 'active', 'APT-999');

        $this->actingAs($admin)
            ->post(route('admin.consultations.cancel', $consultation), [
                'reason_code' => 'admin_override',
                'reason_text' => 'Cancelled by operations.',
            ])
            ->assertRedirect();

        $this->assertSame('cancelled', $consultation->fresh()->status);
        $this->assertDatabaseHas('consultation_cancellations', [
            'consultation_id' => $consultation->id,
            'actor_type' => 'admin',
            'reason_code' => 'admin_override',
        ]);
    }

    private function makeConsultation(string $mode, string $status, string $reference): Consultation
    {
        $customer = $this->userWithRoles(['customer'], ['email' => Str::lower($reference).'@example.test']);
        $lawyerUser = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => Str::lower($reference).'-lawyer@example.test']);
        $lawyer = $this->lawyerProfile($lawyerUser, ['display_name' => $reference.' Counsel']);
        $type = ConsultationType::query()->where('code', 'chat')->firstOrFail();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->where('category_id', $category->id)->firstOrFail();

        return Consultation::query()->create([
            'public_id' => $reference,
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'mode' => $mode,
            'status' => $status,
            'expected_duration_minutes' => 25,
            'price_snapshot' => ['base_minor' => 100000],
            'total_minor' => 100000,
            'currency' => 'INR',
            'scheduled_at' => $mode === 'appointment' ? now()->addDay() : null,
        ]);
    }
}
