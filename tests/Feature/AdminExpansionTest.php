<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\DocumentAnalysisOrder;
use App\Models\DraftingOrder;
use App\Models\LegalSource;

class AdminExpansionTest extends AdminTestCase
{
    public function test_admin_can_manage_fixed_session_packages(): void
    {
        $admin = $this->adminUser();
        $typeId = (int) ConsultationType::query()->where('code', 'video')->firstOrFail()->id;

        $this->actingAs($admin)
            ->get(route('admin.consultation-packages.index'))
            ->assertOk()
            ->assertSee('Fixed consultation sessions');

        $package = ConsultationPackage::query()
            ->where('consultation_type_id', $typeId)
            ->where('duration_minutes', 30)
            ->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.consultation-packages.store'), [
                'consultation_type_id' => $typeId,
                'duration_minutes' => 30,
                'price_minor' => 29900,
                'currency' => 'INR',
            ])
            ->assertSessionHasErrors('consultation_type_id');

        $this->actingAs($admin)
            ->put(route('admin.consultation-packages.update', $package), [
                'consultation_type_id' => $typeId,
                'duration_minutes' => 30,
                'price_minor' => 29900,
                'currency' => 'INR',
                'followup_limit' => 2,
                'includes_written_summary' => 1,
                'sort_order' => 10,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.consultation-packages.index'));

        $this->assertTrue($package->fresh()->is_active);
        $this->assertTrue($package->fresh()->includes_written_summary);
        $this->assertSame(29900, (int) $package->fresh()->price_minor);

        $this->actingAs($admin)
            ->post(route('admin.consultation-packages.store'), [
                'consultation_type_id' => $typeId,
                'duration_minutes' => 20,
                'price_minor' => 19900,
                'currency' => 'INR',
            ])
            ->assertSessionHasErrors('duration_minutes');
    }

    public function test_admin_can_manage_ai_legal_sources(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.sources.store'), [
                'title' => 'Indian Contract Act, 1872',
                'url' => 'https://example.test/contract-act',
                'description' => 'Curated source for the AI Lawyer.',
                'language' => 'en',
                'citation' => 'Indian Contract Act, 1872',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.sources.index'));

        $source = LegalSource::query()->where('title', 'Indian Contract Act, 1872')->firstOrFail();
        $this->assertTrue($source->is_active);

        $this->actingAs($admin)
            ->post(route('admin.sources.store'), [
                'title' => 'Untrusted source',
                'url' => 'http://example.test/insecure',
                'language' => 'en',
            ])
            ->assertSessionHasErrors('url');
    }

    public function test_admin_has_readonly_oversight_of_analysis_and_drafting(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'expansion-customer@example.test']);

        $attachment = Attachment::query()->create([
            'purpose' => 'document_analysis',
            'disk_path' => 'private/test/agreement.txt',
            'original_file_name' => 'agreement.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 10,
            'checksum_sha256' => hash('sha256', 'agreement'),
            'uploaded_by' => $customer->id,
        ]);

        $analysis = DocumentAnalysisOrder::query()->create([
            'user_id' => $customer->id,
            'attachment_id' => $attachment->id,
            'status' => DocumentAnalysisOrder::STATUS_COMPLETED,
            'language' => 'en',
        ]);

        $draft = DraftingOrder::query()->create([
            'user_id' => $customer->id,
            'status' => DraftingOrder::STATUS_AWAITING_REVIEW,
            'draft_type' => 'rental_agreement',
            'language' => 'en',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.document-analysis.index'))
            ->assertOk()
            ->assertSee($analysis->public_id);

        $this->actingAs($admin)
            ->get(route('admin.document-analysis.show', $analysis))
            ->assertOk()
            ->assertSee($analysis->public_id);

        $this->actingAs($admin)
            ->get(route('admin.drafting.index'))
            ->assertOk()
            ->assertSee($draft->public_id);

        $this->actingAs($admin)
            ->get(route('admin.drafting.show', $draft))
            ->assertOk()
            ->assertSee($draft->public_id);

        $this->actingAs($customer)
            ->getJson(route('admin.document-analysis.index'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->getJson(route('admin.drafting.index'))
            ->assertForbidden();
    }
}
