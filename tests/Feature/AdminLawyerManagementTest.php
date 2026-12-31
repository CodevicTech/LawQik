<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AdminLawyerManagementTest extends AdminTestCase
{
    public function test_photo_and_multiple_areas_can_be_created_and_replaced(): void
    {
        Storage::fake('object');
        $photo = fn () => UploadedFile::fake()->createWithContent('lawyer.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $ids = ExpertiseSubcategory::where('is_active', true)->limit(2)->pluck('id')->all();
        $district = District::where('is_active', true)->firstOrFail();
        $this->actingAs($this->adminUser())->get(route('admin.lawyers.create'))->assertOk()->assertSee('expertise_ids[]');
        $this->post(route('admin.lawyers.store'), ['display_name' => 'Test Lawyer', 'email' => 'profile@example.test', 'password' => 'ExamplePassword1', 'password_confirmation' => 'ExamplePassword1', 'photo' => $photo(), 'expertise_ids' => $ids, 'court_district_id' => $district->id, 'practice_state_id' => $district->state_id, 'practice_courts' => ['district']])->assertSessionHasNoErrors();
        $lawyer = LawyerProfile::where('display_name', 'Test Lawyer')->firstOrFail();
        $this->assertCount(2, $lawyer->expertise);
        $this->assertEquals($district->id, $lawyer->court_district_id);
        $old = $lawyer->user->avatar->id;
        $this->get(route('admin.lawyers.edit', $lawyer))->assertOk()->assertSee('lawyer-photos');
        $this->put(route('admin.lawyers.update', $lawyer), ['display_name' => 'Test Lawyer', 'photo' => $photo(), 'expertise_ids' => [$ids[1]]])->assertRedirect(route('admin.lawyers.show', $lawyer))->assertSessionHasNoErrors();
        $this->assertNotEquals($old, $lawyer->fresh()->user->avatar->id);
        $this->assertEquals([$ids[1]], $lawyer->expertise()->where('is_active', true)->pluck('subcategory_id')->all());
    }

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
