<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\DocumentAnalysisOrder;
use App\Models\User;
use App\Services\AiProvider;
use App\Services\DocumentAnalysisService;
use App\Services\DocumentExtractionAdapter;
use Illuminate\Http\UploadedFile;

class DocumentAnalysisTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.default_gateway' => 'manual']);

        $this->app->bind(DocumentExtractionAdapter::class, fn (): DocumentExtractionAdapter => new class implements DocumentExtractionAdapter
        {
            public function extract(Attachment $attachment): array
            {
                return [
                    'status' => 'success',
                    'text' => 'A rental agreement between the parties dated 1 January 2024. The tenant must give two months notice.',
                    'error' => null,
                    'metadata' => ['driver' => 'test'],
                ];
            }
        });

        $this->app->bind(AiProvider::class, fn (): AiProvider => new class implements AiProvider
        {
            public function answer(string $systemPrompt, string $question, string $language): array
            {
                return [
                    'text' => json_encode([
                        'classification' => 'Rental agreement',
                        'parties' => ['Landlord', 'Tenant'],
                        'dates' => ['1 January 2024'],
                        'clauses' => ['Two months notice required'],
                        'provisions' => [],
                        'risks' => ['Notice period must be in writing'],
                        'missing_information' => ['Registered address'],
                        'next_steps' => ['Verify the agreement with an advocate'],
                    ], JSON_THROW_ON_ERROR),
                    'prompt_tokens' => 100,
                    'completion_tokens' => 50,
                    'cost_minor' => 2,
                ];
            }
        });
    }

    public function test_pdf_jpg_and_png_uploads_are_accepted(): void
    {
        $customer = $this->userWithRoles(['customer']);

        foreach (['document.pdf' => 'application/pdf', 'photo.jpg' => 'image/jpeg', 'scan.png' => 'image/png'] as $name => $mime) {
            $this->actingAs($customer, 'sanctum')
                ->withHeaders($this->idempotencyHeader())
                ->postJson('/api/v1/document-analysis/documents', [
                    'file' => UploadedFile::fake()->createWithContent($name, '%PDF-1.4 sample document')->mimeType($mime),
                ])
                ->assertCreated();
        }

        $this->assertSame(3, Attachment::query()->where('purpose', 'document_analysis')->count());
    }

    public function test_spoofed_and_oversized_files_are_rejected(): void
    {
        $customer = $this->userWithRoles(['customer']);
        config(['document.max_bytes' => 1024]);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/document-analysis/documents', [
                'file' => UploadedFile::fake()
                    ->createWithContent('malware.pdf', '<?php system($_GET["cmd"]);')
                    ->mimeType('text/x-php'),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/document-analysis/documents', [
                'file' => UploadedFile::fake()->create('large.pdf', 20, 'application/pdf'),
            ])
            ->assertUnprocessable();

        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_non_owner_cannot_view_another_customers_analysis(): void
    {
        $owner = $this->userWithRoles(['customer'], ['email' => 'analysis-owner@example.test']);
        $other = $this->userWithRoles(['customer'], ['email' => 'analysis-other@example.test']);
        $order = $this->paidOrder($owner);

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/v1/document-analysis/orders/'.$order->public_id)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_extraction_failure_never_fabricates_an_analysis(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->app->bind(DocumentExtractionAdapter::class, fn (): DocumentExtractionAdapter => new class implements DocumentExtractionAdapter
        {
            public function extract(Attachment $attachment): array
            {
                return [
                    'status' => 'extraction_failed',
                    'text' => '',
                    'error' => 'No readable text was found. No analysis was generated.',
                    'metadata' => [],
                ];
            }
        });

        $order = $this->paidOrder($customer);

        $this->assertSame(DocumentAnalysisOrder::STATUS_EXTRACTION_FAILED, $order->fresh()->status);
        $this->assertNull($order->fresh()->result);
        $this->assertStringContainsString('No analysis was generated', (string) $order->fresh()->failure_reason);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'document_analysis.failed',
        ]);
    }

    public function test_successful_analysis_produces_structured_result_and_retention(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $order = $this->paidOrder($customer);
        $result = $order->fresh()->result;

        $this->assertSame(DocumentAnalysisOrder::STATUS_COMPLETED, $order->fresh()->status);
        $this->assertNotNull($result);
        $this->assertSame('Rental agreement', $result->classification);
        $this->assertSame(['Landlord', 'Tenant'], $result->parties);
        $this->assertSame(false, $result->advocate_reviewed);
        $this->assertSame(false, $result->metadata['advocate_approved']);
        $this->assertNotNull($order->fresh()->retention_until);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'event_type' => 'document_analysis.completed',
        ]);
    }

    public function test_ai_output_cannot_claim_advocate_approval(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => 'review-lawyer@example.test']);
        $otherLawyer = $this->userWithRoles(['lawyer'], ['email' => 'other-lawyer@example.test']);
        $order = $this->paidOrder($customer, true);
        $this->actingAs($otherLawyer, 'sanctum')
            ->postJson('/api/v1/document-analysis/orders/'.$order->public_id.'/review', [])
            ->assertForbidden();
        $order->update(['assigned_lawyer_id' => $otherLawyer->id]);

        $this->assertSame(false, (bool) $order->fresh()->result->metadata['advocate_approved']);

        $this->actingAs($otherLawyer, 'sanctum')
            ->postJson('/api/v1/document-analysis/orders/'.$order->public_id.'/review', [])
            ->assertOk();

        $result = $order->fresh()->result;
        $this->assertSame(true, (bool) $result->advocate_reviewed);
        $this->assertSame($otherLawyer->id, $result->advocate_reviewed_by);
        $this->assertSame(true, (bool) $result->metadata['advocate_approved']);

        $this->actingAs($lawyer, 'sanctum')
            ->postJson('/api/v1/document-analysis/orders/'.$order->public_id.'/review', [])
            ->assertForbidden();
    }

    public function test_private_report_requires_signed_url_and_can_be_deleted(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $signed = $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/document-analysis/orders/'.$order->public_id.'/signed-report')
            ->assertOk()
            ->json('data.url');

        $this->get($signed)
            ->assertOk()
            ->assertStreamedContent('A rental agreement between the parties dated 1 January 2024. The tenant must give two months notice.');

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->deleteJson('/api/v1/document-analysis/orders/'.$order->public_id.'/report')
            ->assertOk();

        $this->assertNull($order->fresh()->result->extracted_text_path);
        $this->get($signed)->assertNotFound();
    }

    public function test_customer_can_cancel_and_refund_a_paid_analysis(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/document-analysis/orders/'.$order->public_id.'/cancel', [
                'reason' => 'No longer needed',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'service_order_id' => $order->service_order_id,
            'status' => 'completed',
        ]);
    }

    public function test_expired_private_reports_are_pruned(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $order = $this->paidOrder($customer);

        $this->assertNotNull($order->fresh()->result->extracted_text_path);

        $order->update(['retention_until' => now()->subDay()]);
        $pruned = app(DocumentAnalysisService::class)->pruneExpiredReports();

        $this->assertSame(1, $pruned);
        $this->assertNull($order->fresh()->result->extracted_text_path);
        $this->assertTrue($order->fresh()->result->metadata['report_deleted']);
    }

    public function test_lawyer_queue_only_contains_review_requests_assigned_to_that_advocate(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => 'queue-lawyer@example.test']);
        $otherLawyer = $this->userWithRoles(['lawyer'], ['email' => 'queue-other@example.test']);
        $reviewRequested = $this->paidOrder($customer, true);
        $this->paidOrder($customer);

        $this->assertSame(1, DocumentAnalysisOrder::query()->where('lawyer_review_requested', true)->count());
        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/document-analysis/lawyer/queue')
            ->assertOk()->assertJsonCount(0, 'data.data');
        $reviewRequested->update(['assigned_lawyer_id' => $lawyer->id]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/document-analysis/lawyer/queue')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.public_id', $reviewRequested->public_id);

        $reviewRequested->update(['assigned_lawyer_id' => $otherLawyer->id]);

        $this->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/document-analysis/lawyer/queue')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/document-analysis/lawyer/queue')
            ->assertForbidden();
    }

    private function paidOrder(User $customer, bool $lawyerReviewRequested = false): DocumentAnalysisOrder
    {
        $upload = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/document-analysis/documents', [
                'file' => UploadedFile::fake()->createWithContent('agreement.pdf', '%PDF-1.4 rental agreement'),
            ])
            ->assertCreated();

        $attachment = Attachment::query()->where('public_id', $upload->json('data.public_id'))->firstOrFail();

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/document-analysis/orders', [
                'attachment_public_id' => $attachment->public_id,
                'language' => 'en',
                'lawyer_review_requested' => $lawyerReviewRequested,
            ])
            ->assertCreated();

        $order = DocumentAnalysisOrder::query()
            ->where('public_id', $response->json('data.document_analysis_order.public_id'))
            ->firstOrFail();

        $payment = $response->json('data.payment');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment['public_id'].'/verify', [
                'provider_payment_id' => 'pay_doc_'.$order->id,
            ])
            ->assertOk();

        return $order->fresh();
    }
}
