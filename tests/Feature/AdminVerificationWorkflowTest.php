<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\LawyerVerificationDocument;

class AdminVerificationWorkflowTest extends AdminTestCase
{
    public function test_admin_can_review_the_verification_queue(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'name' => 'Queue Counsel']);
        $submitted = $this->lawyerProfile($user, [
            'display_name' => 'Queue Counsel',
            'verification_status' => 'submitted',
            'is_active' => false,
        ]);
        $approvedUser = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => 'approved@example.test']);
        $this->lawyerProfile($approvedUser, ['verification_status' => 'approved', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.verifications.index', ['status' => 'submitted']))
            ->assertOk()
            ->assertSee('Queue Counsel')
            ->assertDontSee('approved@example.test');

        $this->assertDatabaseHas('lawyer_profiles', ['id' => $submitted->id, 'verification_status' => 'submitted']);
    }

    public function test_admin_can_approve_reject_suspend_and_activate_lawyer(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user, ['verification_status' => 'submitted', 'is_active' => false]);

        $this->actingAs($admin)
            ->post(route('admin.verifications.review', $lawyer), ['decision' => 'approve', 'notes' => 'Approved.'])
            ->assertRedirect(route('admin.verifications.index'));
        $this->assertSame('approved', $lawyer->fresh()->verification_status);
        $this->assertTrue($lawyer->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.verifications.review', $lawyer), ['decision' => 'suspend', 'notes' => 'Suspended.'])
            ->assertRedirect(route('admin.verifications.index'));
        $this->assertSame('suspended', $lawyer->fresh()->verification_status);
        $this->assertFalse($lawyer->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.verifications.review', $lawyer), ['decision' => 'restore', 'notes' => 'Restored.'])
            ->assertRedirect(route('admin.verifications.index'));
        $this->assertSame('approved', $lawyer->fresh()->verification_status);
        $this->assertTrue($lawyer->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.verifications.review', $lawyer), ['decision' => 'reject', 'notes' => 'Insufficient proof.'])
            ->assertRedirect(route('admin.verifications.index'));
        $this->assertSame('rejected', $lawyer->fresh()->verification_status);
        $this->assertFalse($lawyer->fresh()->is_active);
    }

    public function test_admin_can_review_an_uploaded_verification_document(): void
    {
        $admin = $this->adminUser();
        $user = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($user, ['verification_status' => 'submitted']);
        $attachment = Attachment::query()->create([
            'purpose' => 'identity',
            'disk_path' => 'verifications/test-identity.pdf',
            'original_file_name' => 'identity.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'checksum_sha256' => str_repeat('a', 64),
            'scan_status' => 'clean',
            'uploaded_by' => $user->id,
            'is_private' => true,
        ]);
        $document = LawyerVerificationDocument::query()->create([
            'lawyer_profile_id' => $lawyer->id,
            'attachment_id' => $attachment->id,
            'document_type' => 'identity_proof',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.verifications.document', $document), [
                'status' => 'verified',
                'review_notes' => 'Identity confirmed.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lawyer_verification_documents', [
            'id' => $document->id,
            'status' => 'verified',
            'reviewed_by' => $admin->id,
            'review_notes' => 'Identity confirmed.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.document_reviewed',
            'subject_id' => $document->id,
        ]);
    }
}
