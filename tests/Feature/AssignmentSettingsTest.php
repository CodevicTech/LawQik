<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\SystemSetting;
use App\Services\AssignmentSettingsService;
use App\Services\ConsultationService;
use Illuminate\Support\Facades\Artisan;
use Mockery;

class AssignmentSettingsTest extends AdminTestCase
{
    public function test_admin_can_view_and_update_typed_assignment_settings(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('admin.settings.assignment'))
            ->assertOk()
            ->assertSee('Assignment settings')
            ->assertSee('lawyer_response_timeout_seconds')
            ->assertSee('refund_rules');

        $this->actingAs($admin)
            ->put(route('admin.settings.assignment.update'), [
                'lawyer_response_timeout_seconds' => 12,
                'customer_wait_timeout_seconds' => 34,
                'max_attempts' => 7,
                'priority' => 9,
                'auto_reassign_enabled' => 1,
                'refund_rules' => '{"failed_assignment_refund_bps":9000}',
                'manual_assignment_enabled' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(12, $this->settingValue('assignment.lawyer_response_timeout_seconds'));
        $this->assertSame(34, $this->settingValue('assignment.customer_wait_timeout_seconds'));
        $this->assertSame(7, $this->settingValue('assignment.max_attempts'));
        $this->assertSame(9, $this->settingValue('assignment.priority'));
        $this->assertSame(['failed_assignment_refund_bps' => 9000], $this->settingValue('assignment.refund_rules'));
        $this->assertTrue($this->settingValue('assignment.auto_reassign_enabled'));
        $this->assertTrue($this->settingValue('assignment.manual_assignment_enabled'));
        $this->assertSame(7, AuditLog::query()->where('action', 'setting.updated')->count());
    }

    public function test_assignment_setting_form_rejects_invalid_refund_rules_json(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('admin.settings.assignment.update'), [
                'lawyer_response_timeout_seconds' => 30,
                'customer_wait_timeout_seconds' => 45,
                'max_attempts' => 5,
                'priority' => 0,
                'auto_reassign_enabled' => 1,
                'refund_rules' => 'not-json',
                'manual_assignment_enabled' => 1,
            ])
            ->assertSessionHasErrors('refund_rules');
    }

    public function test_seeder_provides_assignment_setting_defaults(): void
    {
        foreach ([
            'assignment.lawyer_response_timeout_seconds',
            'assignment.customer_wait_timeout_seconds',
            'assignment.max_attempts',
            'assignment.priority',
            'assignment.auto_reassign_enabled',
            'assignment.refund_rules',
            'assignment.manual_assignment_enabled',
        ] as $key) {
            $this->assertDatabaseHas('system_settings', ['key' => $key]);
        }

        $settings = app(AssignmentSettingsService::class);

        $this->assertSame(30, $settings->int('assignment.lawyer_response_timeout_seconds', 0));
        $this->assertSame(45, $settings->int('assignment.customer_wait_timeout_seconds', 0));
        $this->assertSame(5, $settings->int('assignment.max_attempts', 0));
        $this->assertSame(0, $settings->int('assignment.priority', -1));
        $this->assertTrue($settings->bool('assignment.auto_reassign_enabled', false));
        $this->assertTrue($settings->bool('assignment.manual_assignment_enabled', false));
        $this->assertNotEmpty($settings->json('assignment.refund_rules', []));
    }

    public function test_expiry_command_runs_all_assignment_sweeps(): void
    {
        $service = Mockery::mock(ConsultationService::class)->makePartial();
        $service->shouldReceive('expireDueOffers')->once()->andReturn(3);
        $service->shouldReceive('expireDueWaitRequests')->once()->andReturn(2);
        $service->shouldReceive('expireStaleAssignments')->once()->andReturn(1);

        $this->app->instance(ConsultationService::class, $service);
        Artisan::setArtisan(null);

        $this->artisan('consultations:expire-offers')
            ->assertSuccessful()
            ->expectsOutputToContain('3 offer(s), 2 wait request(s) and 1 stale assignment(s).');

        Mockery::close();
    }

    public function test_manual_reassignment_rejects_ineligible_lawyer_and_disabled_flag(): void
    {
        $admin = $this->adminUser();
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $consultation = $this->makeConsultation($subcategory, 'offer_sent');

        $eligibleUser = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'eligible-assignment@example.test',
        ]);
        $eligible = $this->lawyerProfile($eligibleUser, ['display_name' => 'Eligible Counsel']);
        $this->onlinePresence($eligible);
        $this->expertiseFor($eligible);

        $ineligibleUser = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'ineligible-assignment@example.test',
        ]);
        $ineligible = $this->lawyerProfile($ineligibleUser, [
            'display_name' => 'Unverified Counsel',
            'verification_status' => 'submitted',
            'is_active' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/reassign', [
                'lawyer_profile_id' => $ineligible->id,
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'LAWYER_NOT_ELIGIBLE');

        $this->assertNull($consultation->fresh()->lawyer_profile_id);

        SystemSetting::query()->where('key', 'assignment.manual_assignment_enabled')
            ->firstOrFail()
            ->update(['value' => false]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/consultations/'.$consultation->public_id.'/reassign', [
                'lawyer_profile_id' => $eligible->id,
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertNull($consultation->fresh()->lawyer_profile_id);
    }

    private function settingValue(string $key): mixed
    {
        return SystemSetting::query()->where('key', $key)->firstOrFail()->value;
    }

    private function makeConsultation(ExpertiseSubcategory $subcategory, string $status): Consultation
    {
        $customer = $this->userWithRoles(['customer'], [
            'email' => 'assignment-customer@example.test',
        ]);
        $type = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        return Consultation::query()->create([
            'customer_id' => $customer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'instant',
            'status' => $status,
            'expected_duration_minutes' => 30,
            'price_snapshot' => [],
            'total_minor' => 100000,
            'currency' => 'INR',
            'assignment_attempts' => 0,
        ]);
    }
}
