<?php

declare(strict_types=1);

namespace Tests\Feature;

class AdminDashboardTest extends AdminTestCase
{
    public function test_dashboard_renders_premium_overview_with_charts(): void
    {
        $admin = $this->adminUser();
        $lawyer = $this->userWithRoles(['lawyer'], ['name' => 'Pending Counsel']);
        $this->lawyerProfile($lawyer, [
            'display_name' => 'Pending Counsel',
            'verification_status' => 'submitted',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Operations dashboard')
            ->assertSee('Revenue &amp; consultation trend', false)
            ->assertSee('trendChart')
            ->assertSee('statusChart')
            ->assertSee('Pending Counsel')
            ->assertSee('Verification queue');
    }
}
