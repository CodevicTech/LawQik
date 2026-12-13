<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerExpertise;
use App\Models\LawyerLanguage;
use App\Models\LawyerServiceArea;
use App\Models\LawyerVerificationDocument;
use App\Models\State;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileDocumentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_customer_can_read_and_update_own_profile(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $state = State::query()->firstOrFail();
        $city = City::query()->where('state_id', $state->id)->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.user.public_id', $customer->public_id);

        $this->actingAs($customer, 'sanctum')
            ->putJson('/api/v1/customer/profile', [
                'date_of_birth' => now()->subYears(30)->toDateString(),
                'gender' => 'female',
                'address' => '12 Court Street',
                'preferred_state_id' => $state->id,
                'preferred_city_id' => $city->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.address', '12 Court Street')
            ->assertJsonPath('data.gender', 'female');

        $this->assertDatabaseHas('customer_profiles', [
            'user_id' => $customer->id,
            'address' => '12 Court Street',
            'preferred_state_id' => $state->id,
            'preferred_city_id' => $city->id,
        ]);

        $this->assertInstanceOf(CustomerProfile::class, $customer->fresh()->customerProfile);
    }

    public function test_lawyer_can_update_profile_expertise_languages_and_service_areas(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Original Name']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $state = State::query()->firstOrFail();

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/profile', [
                'display_name' => 'Updated Advocate',
                'bar_registration_number' => 'BAR-12345',
                'bar_council' => 'State Bar Council',
                'enrollment_year' => (int) now()->subYears(8)->format('Y'),
                'experience_years' => 9,
                'bio' => 'Civil and commercial practice.',
                'accepts_instant' => true,
                'expertise' => [[
                    'subcategory_id' => $subcategory->id,
                    'proficiency_level' => 'advanced',
                    'experience_years' => 7,
                    'is_primary' => true,
                ]],
                'languages' => ['en', 'hi'],
                'service_areas' => [[
                    'state_id' => $state->id,
                    'is_primary' => true,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Updated Advocate')
            ->assertJsonPath('data.bar_registration_number', 'BAR-12345')
            ->assertJsonPath('data.experience_years', 9)
            ->assertJsonPath('data.accepts_instant', true)
            ->assertJsonPath('data.languages.0', 'en')
            ->assertJsonPath('data.expertise.0.subcategory_id', $subcategory->id);

        $this->assertDatabaseHas('lawyer_profiles', [
            'id' => $profile->id,
            'display_name' => 'Updated Advocate',
            'bar_registration_number' => 'BAR-12345',
        ]);
        $this->assertDatabaseHas('lawyer_expertise', [
            'lawyer_profile_id' => $profile->id,
            'subcategory_id' => $subcategory->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('lawyer_languages', [
            'lawyer_profile_id' => $profile->id,
            'language_code' => 'hi',
        ]);
        $this->assertDatabaseHas('lawyer_service_areas', [
            'lawyer_profile_id' => $profile->id,
            'state_id' => $state->id,
            'is_primary' => true,
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->putJson('/api/v1/lawyer/expertise', ['expertise' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.expertise');

        $this->assertDatabaseMissing('lawyer_expertise', ['lawyer_profile_id' => $profile->id]);
    }

    public function test_lawyer_can_upload_view_download_and_delete_private_documents(): void
    {
        Storage::fake('private');

        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $upload = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->createWithContent('identity.pdf', 'private identity proof'),
                'purpose' => 'identity',
                'document_type' => 'identity_proof',
                'document_number' => 'AA1234567',
            ])
            ->assertCreated()
            ->assertJsonPath('data.purpose', 'identity')
            ->assertJsonPath('data.is_private', true)
            ->assertJsonPath('data.original_file_name', 'identity.pdf')
            ->assertJsonStructure(['data' => ['public_id', 'url']]);

        $publicId = $upload->json('data.public_id');
        $attachment = Attachment::query()->where('public_id', $publicId)->firstOrFail();

        Storage::disk('private')->assertExists($attachment->disk_path);

        $this->assertDatabaseHas('lawyer_verification_documents', [
            'lawyer_profile_id' => $profile->id,
            'attachment_id' => $attachment->id,
            'document_type' => 'identity_proof',
            'status' => 'pending',
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/documents')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.verification.document_type', 'identity_proof')
            ->assertJsonStructure(['data' => ['data' => [['url']]]]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/documents/'.$publicId)
            ->assertOk()
            ->assertJsonStructure(['data' => ['url']]);

        $this->get($upload->json('data.url'))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=identity.pdf');

        $otherLawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($otherLawyer);

        $this->actingAs($otherLawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/documents/'.$publicId)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($lawyer, 'sanctum')
            ->deleteJson('/api/v1/lawyer/documents/'.$publicId)
            ->assertOk();

        Storage::disk('private')->assertMissing($attachment->disk_path);
        $this->assertSoftDeleted('attachments', ['id' => $attachment->id]);
    }

    public function test_lawyer_can_submit_verification_documents_and_read_status(): void
    {
        Storage::fake('private');

        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer, ['verification_status' => 'draft']);

        $upload = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->create('bar-certificate.pdf', 10, 'application/pdf'),
                'purpose' => 'verification',
            ])
            ->assertCreated();

        $attachment = Attachment::query()->where('public_id', $upload->json('data.public_id'))->firstOrFail();

        $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/verification/submit', [
                'documents' => [[
                    'attachment_id' => $attachment->id,
                    'document_type' => 'bar_certificate',
                    'document_number' => 'BAR-9988',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'submitted');

        $this->assertDatabaseHas('lawyer_verification_documents', [
            'lawyer_profile_id' => $profile->id,
            'attachment_id' => $attachment->id,
            'document_type' => 'bar_certificate',
            'status' => 'pending',
        ]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/verification/status')
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'submitted')
            ->assertJsonPath('data.checklist.bar_certificate', true)
            ->assertJsonPath('data.documents.0.file.public_id', $attachment->public_id);
    }

    public function test_lawyer_dashboard_returns_zeroed_counts_for_new_profile(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/dashboard')
            ->assertOk()
            ->assertJsonPath('data.profile_id', $profile->id)
            ->assertJsonPath('data.average_rating', 0)
            ->assertJsonPath('data.published_reviews', 0)
            ->assertJsonPath('data.active_consultations', 0)
            ->assertJsonPath('data.completed_consultations', 0)
            ->assertJsonPath('data.pending_offers', 0);
    }

    public function test_lawyer_cannot_read_another_lawyers_private_document_by_unsigned_url(): void
    {
        Storage::fake('private');

        $owner = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($owner);

        $upload = $this->actingAs($owner, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->create('note.pdf', 8, 'application/pdf'),
                'purpose' => 'private-note',
            ])
            ->assertCreated();

        $otherLawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($otherLawyer);

        $this->actingAs($otherLawyer, 'sanctum')
            ->getJson('/api/v1/documents/'.$upload->json('data.public_id').'/download')
            ->assertForbidden();

        $this->assertDatabaseCount(LawyerVerificationDocument::class, 0);
        $this->assertDatabaseCount(LawyerServiceArea::class, 0);
        $this->assertDatabaseCount(LawyerLanguage::class, 0);
        $this->assertDatabaseCount(LawyerExpertise::class, 0);
    }
}
