<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Consultation;
use App\Models\ConsultationEvent;
use App\Models\ConsultationMessage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsultationChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');
    }

    public function test_customer_and_lawyer_can_send_text_and_attachment_messages(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/messages';

        $textMessage = $this->actingAs($customer, 'sanctum')
            ->postJson($endpoint, ['body' => 'Please review the attached lease.'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sender_type', 'customer')
            ->assertJsonPath('data.sender_user_id', $customer->id)
            ->assertJsonPath('data.body', 'Please review the attached lease.')
            ->assertJsonPath('data.attachment_id', null)
            ->assertJsonPath('data.is_read', false)
            ->json('data.id');

        $fileName = 'lease-'.Str::lower(Str::random(8)).'.pdf';
        $attachmentResponse = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/attachments', [
                'file' => UploadedFile::fake()->create($fileName, 8, 'application/pdf'),
                'purpose' => 'consultation',
            ])
            ->assertCreated()
            ->assertJsonPath('data.original_file_name', $fileName)
            ->assertJsonPath('data.purpose', 'consultation');

        $attachmentId = $attachmentResponse->json('data.id');
        $attachment = Attachment::query()->findOrFail($attachmentId);
        Storage::disk('private')->assertExists($attachment->disk_path);

        $attachmentMessage = $this->actingAs($customer, 'sanctum')
            ->postJson($endpoint, ['attachment_id' => $attachmentId])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'customer')
            ->assertJsonPath('data.body', null)
            ->assertJsonPath('data.attachment_id', $attachmentId)
            ->json('data.id');

        $replyMessage = $this->actingAs($lawyer, 'sanctum')
            ->postJson($endpoint, ['body' => 'I have the lease and will review it today.'])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'lawyer')
            ->assertJsonPath('data.sender_user_id', $lawyer->id)
            ->json('data.id');

        $this->assertNotSame($textMessage, $attachmentMessage);
        $this->assertNotSame($attachmentMessage, $replyMessage);
        $this->assertDatabaseCount('consultation_messages', 3);
        $this->assertDatabaseHas('attachments', [
            'id' => $attachmentId,
            'attachable_type' => Consultation::class,
            'attachable_id' => $consultation->id,
            'uploaded_by' => $customer->id,
        ]);
    }

    public function test_message_history_is_paginated(): void
    {
        config(['api.pagination.default_per_page' => 5]);

        [, , $consultation] = $this->consultationWithParticipants('accepted');
        $baseTime = now()->startOfSecond();
        $messages = [];

        for ($index = 1; $index <= 12; $index++) {
            $messages[] = ConsultationMessage::query()->create([
                'consultation_id' => $consultation->id,
                'sender_type' => 'customer',
                'sender_user_id' => $consultation->customer_id,
                'body' => 'History message '.$index,
                'is_read' => false,
                'sent_at' => $baseTime->addSeconds($index),
            ]);
        }

        $this->actingAs($consultation->customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/messages?page=2')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.total', 12)
            ->assertJsonPath('data.meta.current_page', 2)
            ->assertJsonPath('data.meta.per_page', 5)
            ->assertJsonCount(5, 'data.data')
            ->assertJsonPath('data.data.0.id', $messages[6]->id)
            ->assertJsonPath('data.data.4.id', $messages[2]->id);
    }

    public function test_read_receipt_marking_is_idempotent(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');

        $messageId = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Please confirm receipt.',
            ])
            ->assertCreated()
            ->json('data.id');

        $readEndpoint = '/api/v1/consultations/'.$consultation->public_id.'/messages/'.$messageId.'/read';

        $this->actingAs($lawyer, 'sanctum')
            ->postJson($readEndpoint)
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $eventCount = ConsultationEvent::query()->where('consultation_id', $consultation->id)->count();

        $this->actingAs($lawyer, 'sanctum')
            ->postJson($readEndpoint)
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->assertDatabaseHas('consultation_messages', [
            'id' => $messageId,
            'is_read' => true,
        ]);
        $this->assertSame(1, ConsultationMessage::query()->where('consultation_id', $consultation->id)->count());
        $this->assertSame($eventCount, ConsultationEvent::query()->where('consultation_id', $consultation->id)->count());
    }

    public function test_sender_cannot_mark_own_message_as_read(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');

        $customerMessageId = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Message from the customer.',
            ])
            ->assertCreated()
            ->json('data.id');

        $lawyerMessageId = $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Message from the lawyer.',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages/'.$lawyerMessageId.'/read')
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages/'.$lawyerMessageId.'/read')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages/'.$customerMessageId.'/read')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('consultation_messages', ['id' => $lawyerMessageId, 'is_read' => true]);
        $this->assertDatabaseHas('consultation_messages', ['id' => $customerMessageId, 'is_read' => false]);
    }

    public function test_attachment_uploaded_by_another_user_is_rejected(): void
    {
        [$customer, $lawyer, $consultation] = $this->consultationWithParticipants('accepted');

        $attachmentId = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/attachments', [
                'file' => UploadedFile::fake()->create('lawyer-note.pdf', 8, 'application/pdf'),
                'purpose' => 'consultation',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$consultation->public_id.'/messages', [
                'body' => 'Trying to attach a lawyer-owned file.',
                'attachment_id' => $attachmentId,
            ])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('consultation_messages', 0);
    }

    public function test_cross_consultation_attachment_is_rejected(): void
    {
        [$customer, , $firstConsultation] = $this->consultationWithParticipants('accepted');
        [, , $secondConsultation] = $this->consultationWithParticipants('accepted', $customer);

        $attachmentId = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/'.$firstConsultation->public_id.'/attachments', [
                'file' => UploadedFile::fake()->create('other-consultation.pdf', 8, 'application/pdf'),
                'purpose' => 'consultation',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertDatabaseHas('attachments', [
            'id' => $attachmentId,
            'attachable_type' => Consultation::class,
            'attachable_id' => $firstConsultation->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/'.$secondConsultation->public_id.'/messages', [
                'body' => 'This attachment belongs to a different consultation.',
                'attachment_id' => $attachmentId,
            ])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseMissing('consultation_messages', [
            'consultation_id' => $secondConsultation->id,
            'attachment_id' => $attachmentId,
        ]);
    }

    public function test_client_temp_id_deduplicates_optimistic_message_retries(): void
    {
        [$customer, , $consultation] = $this->consultationWithParticipants('accepted');
        $clientTempId = 'temp-'.(string) Str::ulid();
        $endpoint = '/api/v1/consultations/'.$consultation->public_id.'/messages';

        $firstId = $this->actingAs($customer, 'sanctum')
            ->postJson($endpoint, [
                'body' => 'Optimistic message from the client.',
                'client_temp_id' => $clientTempId,
            ])
            ->assertCreated()
            ->json('data.id');

        $secondId = $this->actingAs($customer, 'sanctum')
            ->postJson($endpoint, [
                'body' => 'Optimistic message from the client.',
                'client_temp_id' => $clientTempId,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertSame($firstId, $secondId);
        $this->assertSame(1, ConsultationMessage::query()->where('consultation_id', $consultation->id)->count());
    }

    /**
     * @return array{0: User, 1: User, 2: Consultation, 3: LawyerProfile}
     */
    private function consultationWithParticipants(string $status, ?User $customer = null): array
    {
        $customer ??= $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => $status,
            'expected_duration_minutes' => $type->initial_minutes,
            'billed_minutes' => $type->initial_minutes,
            'price_snapshot' => [],
            'tax_snapshot' => [],
            'commission_snapshot' => [],
            'total_minor' => 10_000,
            'currency' => 'INR',
        ]);

        return [$customer, $lawyer, $consultation, $profile];
    }
}
