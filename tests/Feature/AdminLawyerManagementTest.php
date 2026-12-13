<?php

declare(strict_types=1);

namespace Tests\Feature;

class AdminLawyerManagementTest extends AdminTestCase
{
    public function test_admin_can_list_and_filter_lawyers(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['name' => 'Alice Advocate', 'email' => 'alice@example.test']);
        $lawyer = $this->lawyerProfile($user, ['display_name' => 'Alice Advocate', 'verification_status' => 'submitted']);

        $this->actingAs($admin)
            ->get(route('admin.lawyers.index', ['q' => 'Alice', 'status' => 'submitted']))
            ->assertOk()
            ->assertSee('Alice Advocate')
            ->assertSee('submitted');

        $this->assertDatabaseHas('lawyer_profiles', ['id' => $lawyer->id, 'verification_status' => 'submitted']);
    }

    public function test_admin_can_update_lawyer_profile(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user, ['display_name' => 'Old Name']);

        $this->actingAs($admin)
            ->put(route('admin.lawyers.update', $lawyer), [
                'display_name' => 'New Name',
                'bar_registration_number' => 'BAR-123',
                'experience_years' => 8,
                'bio' => 'Civil litigation specialist.',
            ])
            ->assertRedirect(route('admin.lawyers.show', $lawyer));

        $this->assertDatabaseHas('lawyer_profiles', [
            'id' => $lawyer->id,
            'display_name' => 'New Name',
            'bar_registration_number' => 'BAR-123',
            'experience_years' => 8,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lawyer.updated', 'subject_id' => $lawyer->id]);
    }

    public function test_admin_can_approve_suspend_and_restore_lawyer(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user, ['verification_status' => 'submitted', 'is_active' => false, 'accepts_instant' => false]);

        $this->actingAs($admin)
            ->post(route('admin.lawyers.review', $lawyer), ['decision' => 'approve', 'notes' => 'Documents verified.'])
            ->assertRedirect();

        $this->assertSame('approved', $lawyer->fresh()->verification_status);
        $this->assertTrue($lawyer->fresh()->is_active);
        $this->assertDatabaseHas('verification_reviews', ['lawyer_profile_id' => $lawyer->id, 'decision' => 'approve']);

        $this->actingAs($admin)
            ->post(route('admin.lawyers.review', $lawyer), ['decision' => 'suspend', 'notes' => 'Complaint under review.'])
            ->assertRedirect();

        $this->assertSame('suspended', $lawyer->fresh()->verification_status);
        $this->assertFalse($lawyer->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.lawyers.review', $lawyer), ['decision' => 'restore', 'notes' => 'Issue resolved.'])
            ->assertRedirect();

        $this->assertSame('approved', $lawyer->fresh()->verification_status);
        $this->assertTrue($lawyer->fresh()->is_active);
    }

    public function test_review_validation_rejects_unknown_decision(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user);

        $this->actingAs($admin)
            ->post(route('admin.lawyers.review', $lawyer), ['decision' => 'unknown'])
            ->assertSessionHasErrors('decision');
    }

    public function test_admin_can_toggle_instant_availability(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user, ['accepts_instant' => true]);

        $this->actingAs($admin)
            ->post(route('admin.lawyers.instant', $lawyer))
            ->assertRedirect();

        $this->assertFalse($lawyer->fresh()->accepts_instant);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lawyer.instant_toggled', 'subject_id' => $lawyer->id]);
    }
}
