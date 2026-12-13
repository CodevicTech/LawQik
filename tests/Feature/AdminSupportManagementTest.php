<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\Dispute;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Str;

class AdminSupportManagementTest extends AdminTestCase
{
    public function test_admin_can_list_and_resolve_customer_complaints(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'complaint-customer@example.test']);
        $consultation = $this->makeConsultation($customer);
        $dispute = Dispute::query()->create([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => $consultation->id,
            'opened_by' => $customer->id,
            'reason' => 'Lawyer did not join the scheduled call.',
            'status' => 'open',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.complaints.index'))
            ->assertOk()
            ->assertSee($dispute->public_id)
            ->assertSee('Lawyer did not join the scheduled call.');

        $this->actingAs($admin)
            ->get(route('admin.complaints.show', $dispute))
            ->assertOk()
            ->assertSee('Resolve complaint');

        $this->actingAs($admin)
            ->post(route('admin.complaints.resolve', $dispute), [
                'decision' => 'resolve',
                'summary' => 'Verified no-show; refund issued.',
            ])
            ->assertRedirect();

        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->assertSame('Verified no-show; refund issued.', $dispute->fresh()->resolution['summary']);
        $this->assertSame('completed', $consultation->fresh()->status);
    }

    public function test_admin_can_assign_reply_to_and_close_support_tickets(): void
    {
        $admin = $this->adminUser();
        $staff = $this->staffUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'ticket-customer@example.test']);

        $ticket = Ticket::query()->create([
            'public_id' => (string) Str::ulid(),
            'user_id' => $customer->id,
            'subject' => 'Refund not received',
            'category' => 'billing',
            'priority' => 'high',
            'status' => 'open',
        ]);
        TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $customer->id,
            'body' => 'I am still waiting for my refund.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.tickets.index'))
            ->assertOk()
            ->assertSee($ticket->public_id)
            ->assertSee('Refund not received');

        $this->actingAs($admin)
            ->get(route('admin.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('I am still waiting for my refund.');

        $this->actingAs($admin)
            ->post(route('admin.tickets.assign', $ticket), ['assignee_id' => $staff->id])
            ->assertRedirect();

        $this->assertSame($staff->id, $ticket->fresh()->assignee_id);
        $this->assertSame('pending', $ticket->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.tickets.reply', $ticket), [
                'body' => 'We have escalated your refund to the finance team.',
                'is_internal' => 0,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->id,
            'body' => 'We have escalated your refund to the finance team.',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.tickets.close', $ticket))
            ->assertRedirect();

        $this->assertSame('closed', $ticket->fresh()->status);
    }

    private function makeConsultation(User $customer): Consultation
    {
        $lawyerUser = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'complaint-lawyer@example.test',
        ]);
        $lawyer = $this->lawyerProfile($lawyerUser, ['display_name' => 'Complaint Counsel']);
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->where('category_id', $category->id)->firstOrFail();

        return Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => 'disputed',
            'expected_duration_minutes' => 30,
            'price_snapshot' => ['base_minor' => 100000],
            'total_minor' => 100000,
            'currency' => 'INR',
            'scheduled_at' => now()->addDay(),
        ]);
    }
}
