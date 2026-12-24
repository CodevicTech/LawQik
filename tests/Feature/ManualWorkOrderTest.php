<?php

namespace Tests\Feature;

use App\Events\CallSignaling;
use App\Jobs\AssignConsultation;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\Notification;
use App\Models\Payment;
use App\Services\ConsultationService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class ManualWorkOrderTest extends AdminTestCase
{
    public function test_protected_orders_wait_for_admin_and_share_the_same_workspace(): void
    {
        Queue::fake();
        Event::fake([CallSignaling::class]);
        $admin = $this->adminUser();
        $customer = $this->userWithRoles();
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'status' => 'active']);
        $profile = $this->lawyerProfile($lawyer, ['accepts_instant' => false]);
        $other = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'status' => 'active']);
        $replacement = $this->lawyerProfile($other);
        $area = $this->expertiseFor($profile);
        $service = app(ConsultationService::class);
        foreach ([['document_review' => ['type' => 'Sale deed']], ['custom_service' => ['document_drafting' => true, 'title' => 'RTI']], ['custom_service' => ['featured_business' => true, 'title' => 'GST']]] as $rules) {
            $order = Consultation::create([
                'customer_id' => $customer->id, 'consultation_type_id' => ConsultationType::where('code', 'chat')->firstOrFail()->id,
                'category_id' => $area->category_id, 'subcategory_id' => $area->id, 'mode' => 'instant', 'status' => 'pending_payment',
                'expected_duration_minutes' => 30, 'price_snapshot' => ['rules' => $rules, 'base_minor' => 99900],
                'total_minor' => 99900, 'currency' => 'INR', 'metadata' => isset($rules['custom_service']) ? ['custom_service_id' => 42] : [],
            ]);
            $payment = Payment::create(['customer_id' => $customer->id, 'consultation_id' => $order->id, 'amount_minor' => 99900,
                'total_minor' => 99900, 'currency' => 'INR', 'provider' => 'manual', 'provider_order_id' => (string) Str::ulid(),
                'status' => 'captured', 'captured_at' => now()]);
            $service->activateAfterPayment($order);
            $order->refresh();
            $this->assertNull($order->expires_at);
            $this->assertNull($service->assignNext($order));
            $service->retryWaitingAssignments();
            $this->assertFalse($order->offers()->exists());
            $this->actingAs($admin)->get('/admin/orders?unassigned=1')->assertOk()->assertSee($order->public_id);
            $this->get(route('admin.consultations.show', $order))->assertOk()->assertSee('Assign and notify');
            $this->get(route('admin.paid-orders.show', $payment))->assertOk()->assertSee('Assign and notify');
            $this->post(route('admin.consultations.reassign', $order), ['lawyer_profile_id' => $profile->id])->assertRedirect();
            $order->refresh();
            $this->assertSame('accepted', $order->status);
            $this->assertTrue($service->isParticipant($order, $customer));
            $this->assertTrue($service->isParticipant($order, $lawyer));
            $this->assertFalse($service->isParticipant($order, $other));
            $this->assertEquals(2, Notification::where('event_type', 'consultation.reassigned')->whereIn('user_id', [$customer->id, $lawyer->id])->where('data->consultation_id', $order->public_id)->count());
            foreach ([[$lawyer, $customer], [$customer, $lawyer]] as [$caller,$recipient]) {
                $call = $service->inviteCall($caller, $order, ['sdp' => 'test-offer', 'mode' => 'audio']);
                $this->assertSame('connected', $service->answerCall($recipient, $order, ['sdp' => 'test-answer', 'session_id' => $call->public_id])->status);
                $service->endCall($order, $caller, $call->public_id);
                $this->assertSame('accepted', $order->fresh()->status);
            }
            $this->post(route('admin.consultations.reassign', $order), ['lawyer_profile_id' => $replacement->id, 'previous_lawyer_id' => 0])->assertStatus(409);
            $this->post(route('admin.consultations.reassign', $order), ['lawyer_profile_id' => $replacement->id, 'previous_lawyer_id' => $profile->id])->assertRedirect();
            $order->refresh();
            $this->assertFalse($service->isParticipant($order, $lawyer));
            $this->assertTrue($service->isParticipant($order, $other));
        }
        Queue::assertNotPushed(AssignConsultation::class);
    }
}
