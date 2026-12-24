<?php

namespace Tests\Feature;

use App\Services\AdminService;
use App\Services\AuthService;
use App\Services\LawyerPriceApprovalService;
use App\Services\PayoutService;
use App\Services\PricingService;
use Illuminate\Support\Facades\Queue;

class LawyerControlsTest extends AdminTestCase
{
    public function test_profile_controls_and_payout_versions(): void
    {
        Queue::fake();
        $admin = $this->adminUser();
        $customer = app(AuthService::class)->registerCustomer(['name' => 'Client', 'email' => 'clienttest@example.test', 'password' => 'local-example-0'], false)['user'];
        $this->assertSame('active', $customer->status);
        $user = app(AuthService::class)->registerLawyer(['name' => 'Test Lawyer', 'email' => 'lawyertest@example.test', 'password' => 'local-example-0'], false)['user'];
        $this->assertSame('active', $user->status);
        $profile = $user->lawyerProfile;
        $this->assertFalse($profile->is_active);
        $area = $this->expertiseFor($profile);
        app(AdminService::class)->reviewVerification($admin, $profile, 'approve', null);
        $this->assertDatabaseHas('notifications', ['event_type' => 'verification.activated', 'user_id' => $user->id]);
        $this->actingAs($admin);
        foreach ([0, 1] as $enabled) {
            $this->post(route('admin.lawyers.service', $profile), ['key' => 'video', 'enabled' => $enabled])->assertRedirect();
            $this->assertSame((bool) $enabled, in_array('video', $profile->fresh()->consultation_modes));
        }
        foreach (['chat', 'voice', 'video'] as $mode) {
            app(LawyerPriceApprovalService::class)->request($user, ['consultation_type_code' => $mode, 'duration_minutes' => 15, 'requested_amount_minor' => 99900]);
            $quote = app(PricingService::class)->quote($customer, $mode, $area->id, 15, $profile->id);
            $this->assertEquals(99900, $quote->base_minor);
        }
        $service = app(PayoutService::class);
        $bank = $service->createAccount($user, ['type' => 'bank', 'holder_name' => 'First', 'bank_name' => 'Bank', 'account_number' => '000011112222', 'ifsc' => 'TEST0000001', 'is_default' => true]);
        $this->get(route('admin.lawyers.payouts'))->assertOk()->assertSee('Test Lawyer');
        $this->post(route('admin.lawyers.payout', [$profile, $bank]), ['decision' => 'approve'])->assertRedirect();
        $this->assertTrue($bank->fresh()->is_verified);
        $data = ['type' => 'upi', 'holder_name' => 'Second', 'upi_id' => 'test@demo', 'is_default' => true];
        $new = $service->updateAccount($user, $bank, $data);
        $this->assertFalse($new->is_verified);
        $this->assertTrue($bank->fresh()->is_default);
        $service->reviewAccount($admin, $new, false, 'Mismatch');
        $this->assertTrue($bank->fresh()->is_verified);
        $new = $service->updateAccount($user, $bank, $data);
        $service->reviewAccount($admin, $new, true, null);
        $this->assertSoftDeleted($bank);
        $this->assertTrue($new->fresh()->is_default);
        $this->get(route('admin.lawyers.show', $profile))->assertOk()->assertSee('First')->assertSee('Second')->assertSee('999.00')->assertDontSee('test@demo');
        $this->post(route('admin.lawyers.reveal', [$profile, $new->id]))->assertOk()->assertSee('test@demo');
        $this->actingAs($customer)->post(route('admin.lawyers.reveal',[$profile, $new->id]))->assertForbidden();
    }
}
