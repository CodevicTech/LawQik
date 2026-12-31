<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceRequest;
use App\Models\Payment;
use App\Models\PriceRule;
use App\Models\ServiceFee;
use App\Models\ServiceOrder;
use App\Models\WrittenAdviceOrder;
use App\Services\CatalogService;
use App\Services\ConsultationService;
use App\Services\PricingService;
use Database\Seeders\BusinessServiceSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class AdminMarketplaceTest extends AdminTestCase
{
    public function test_admin_can_reject_and_then_approve_a_lawyer_service_request(): void
    {
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $type = app(CatalogService::class)->documentTypes()[0];
        $key = CatalogService::documentPreference($type['name'], (int) $type['subcategory_id']);
        $path = '/api/v1/lawyer/offered-services';

        Sanctum::actingAs($lawyer);
        $this->postJson($path.'/requests', ['service_key' => $key])->assertOk();
        $row = LawyerServiceRequest::query()->firstOrFail();
        $review = route('admin.lawyer-service-requests.review', $row);
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.lawyer-service-requests.index'))->assertOk()->assertSee($type['name']);
        $this->post($review, ['decision' => 'rejected'])->assertSessionHasErrors('reason');
        $this->post($review, ['decision' => 'rejected', 'reason' => 'Provide experience details.'])->assertSessionHasNoErrors();

        Sanctum::actingAs($lawyer);
        $this->getJson($path)->assertOk()->assertJsonPath('data.enable_requests.0.reason', 'Provide experience details.');
        $this->postJson($path.'/requests', ['service_key' => $key])->assertOk();
        $this->actingAs($admin)->post($review, ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $row->refresh()->status);
        $this->assertTrue($profile->expertise()->where('subcategory_id', $type['subcategory_id'])->where('is_active', true)->exists());
    }

    public function test_admin_can_publish_an_additional_drafting_option(): void
    {
        $area = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $this->actingAs($this->adminUser());
        $this->get(route('admin.service-fees.create', ['drafting' => 1]))
            ->assertOk()
            ->assertSee('Add drafting option')
            ->assertSee('value="1" checked', false);

        $this->post(route('admin.service-fees.store'), [
            'service_type' => ServiceFee::CUSTOM,
            'subcategory_id' => $area->id,
            'title' => 'Partnership Agreement Draft',
            'amount_minor' => 179900,
            'currency' => 'INR',
            'is_active' => true,
            'document_drafting' => true,
            'lawyer_percentage' => 75,
            'allow_upload' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $catalogue = $this->getJson('/api/v1/apps/client/contacts')->assertOk()->json('data.custom_services');
        $option = collect($catalogue)->firstWhere('title', 'Partnership Agreement Draft');
        $this->assertTrue($option['document_drafting']);
        $this->assertTrue($option['allow_upload']);
        $this->assertSame(179900, $option['total_minor']);
        $this->assertSame(134925, ServiceFee::query()->where('public_id', $option['public_id'])->firstOrFail()->lawyer_payout_minor);
    }

    public function test_drafting_uses_admin_fee_and_share_without_pages_or_session_input(): void
    {
        $fee = ServiceFee::query()->where('title', 'RTI Application Draft')->firstOrFail();
        $this->assertSame(99900, $fee->total_minor);
        $this->actingAs($this->adminUser())->put(route('admin.service-fees.update', $fee), [
            'service_type' => ServiceFee::CUSTOM,
            'subcategory_id' => $fee->subcategory_id,
            'title' => $fee->title,
            'amount_minor' => 119900,
            'currency' => 'INR',
            'is_active' => true,
            'document_drafting' => true,
            'lawyer_percentage' => 70,
            'allow_upload' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $form = $fee->fresh()->catalogueEntry();
        $service = app(ConsultationService::class);
        $booking = $service->createInstant($this->userWithRoles(['customer']), [
            'custom_service' => $fee->public_id,
            'service_form_revision' => $form['form_revision'],
            'service_answers' => ['Draft an RTI application for project records.'],
        ]);

        $this->assertTrue($form['document_drafting']);
        $this->assertSame(119900, $booking->total_minor);
        $this->assertSame(83930, $booking->lawyer_payout_minor);
        $this->assertSame(['What should the draft cover?'], array_column($form['fields'], 'label'));
        $this->assertSame(30, $booking->expected_duration_minutes);
    }

    public function test_private_chat_uses_base_or_selected_lawyer_price_and_rechecks_availability(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $area = $this->expertiseFor($lawyer);
        $presence = $this->onlinePresence($lawyer);
        $this->actingAs($this->adminUser())->put(route('admin.pricing.base.update'), [
            'prices' => array_fill_keys(['chat', 'voice', 'video'], [15 => 699, 30 => 1399, 45 => 2099]),
            'instant' => ['chat' => [15 => 525]],
        ])->assertSessionHasNoErrors();
        PriceRule::query()->create([
            'scope_type' => 'lawyer', 'scope_id' => $lawyer->id,
            'consultation_type_id' => ConsultationType::query()->where('code', 'chat')->firstOrFail()->id,
            'duration_minutes' => 15, 'amount_minor' => 95000, 'currency' => 'INR',
            'effective_from' => now()->subMinute(), 'is_active' => true,
        ]);
        Sanctum::actingAs($customer);
        $session = ['consultation_type_code' => 'chat', 'subcategory_id' => $area->id, 'duration_minutes' => 15];
        $url = '/api/v1/consultations/private-chat';
        foreach ([null, $lawyer->id] as $id) {
            $quote = $this->postJson('/api/v1/pricing/quote', array_filter($session + ['lawyer_profile_id' => $id]))
                ->assertOk()->assertJsonPath('data.base_minor', $id ? 95000 : 69900)->json('data.total_minor');
            $payload = array_filter($session + ['preferred_lawyer_profile_id' => $id, 'private_chat_total_minor' => $quote, 'notes' => 'Private issue']);
            $this->postJson($url, $payload, $this->idempotencyHeader())->assertCreated()->assertJsonPath('data.total_minor', $quote);
        }
        $this->postJson($url, [...$payload, 'private_chat_total_minor' => 1], $this->idempotencyHeader())->assertConflict();
        $presence->update(['status' => 'offline']);
        $this->postJson($url, $payload, $this->idempotencyHeader())->assertConflict();
    }

    public function test_catalogue_upgrade_reprices_defaults_and_preserves_custom_fees(): void
    {
        $gst = ServiceFee::query()->where('title', 'GST Registration')->firstOrFail();
        $gst->update(['amount_minor' => 99900, 'total_minor' => 99900, 'lawyer_payout_minor' => 99900]);
        $custom = ServiceFee::query()->where('title', 'GST Filing')->firstOrFail();
        $custom->update(['amount_minor' => 110000, 'total_minor' => 110000, 'lawyer_payout_minor' => 110000]);
        $chat = ConsultationPackage::query()->whereHas('consultationType', fn ($query) => $query->where('code', 'chat'))
            ->where('duration_minutes', 15)->firstOrFail();
        $chat->update(['price_minor' => 49900]);
        $migration = require database_path('migrations/2026_12_29_100001_expand_business_services_and_chat_fees.php');
        $migration->up();
        $this->assertSame(29900, $chat->refresh()->price_minor);
        $this->assertSame(79900, $gst->refresh()->total_minor);
        $this->assertSame(79900, $gst->lawyer_payout_minor);
        $this->assertSame(110000, $custom->refresh()->total_minor);
    }

    public function test_featured_business_services_use_admin_prices_without_resetting_on_seed(): void
    {
        $catalogue = $this->getJson('/api/v1/apps/client/contacts')->assertOk()->json('data.custom_services');
        $featured = collect($catalogue)->where('featured_business', true);
        $this->assertSame([
            'Company Registration Consultation', 'GST Registration', 'GST Filing', 'FSSAI Basic Registration',
            'Trademark Registration', 'Udyam Document Review',
        ], $featured->take(6)->pluck('title')->all());
        $fees = $featured->pluck('total_minor', 'title');
        $this->assertSame(79900, $fees['GST Filing']);
        $this->assertSame(449900, $fees['Private Limited Company Registration']);
        $this->assertSame(199900, $fees['Trademark Registration']);
        $this->assertSame(149900, $fees['Import Export Code (IEC)']);
        foreach ($featured as $entry) {
            $this->assertSame([
                'Contact person’s full name',
                'WhatsApp number',
                'Preferred contact date',
                'Preferred contact time (IST)',
                'Company or proposed business name',
                'State or union territory',
                'Type of business',
                'Describe your business',
            ], array_column(array_slice($entry['fields'], 0, 8), 'label'));
            $this->assertStringContainsString('within 12 hours', $entry['payment_note']);
        }

        $entry = $featured->first();
        $customer = $this->userWithRoles();
        $booking = app(ConsultationService::class)->createInstant($customer, [
            'custom_service' => $entry['public_id'],
            'service_form_revision' => $entry['form_revision'],
            'service_answers' => ['Asha Rao', '+919876543210', '2027-01-12', '11:30', 'Example Retail', 'Karnataka', 'Retail', 'A local clothing shop', 'Example Retail'],
        ]);
        $this->assertSame(99900, $booking->total_minor);
        $this->assertContains(['label' => 'WhatsApp number', 'value' => '+919876543210'], $booking->fresh()->metadata['order_answers']);
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/consultations/'.$booking->public_id)
            ->assertOk()->assertJsonPath('data.order_answers.1.value', '+919876543210');
        $booking->update(['metadata' => collect($booking->metadata)->except('order_answers')->all()]);
        $this->getJson('/api/v1/consultations/'.$booking->public_id)
            ->assertOk()->assertJsonPath('data.order_answers.1.value', '+919876543210');
        app(ConsultationService::class)->activateAfterPayment($booking);
        $booking->refresh();
        $this->assertTrue($booking->metadata['business_callback_pending']);
        $this->assertNull($booking->expires_at);
        $this->assertNull(app(ConsultationService::class)->assignNext($booking));
        $this->assertStringContainsString("Describe your business:\nA local clothing shop", $booking->metadata['notes']);

        $fee = ServiceFee::query()->where('public_id', $featured->first()['public_id'])->firstOrFail();
        $this->actingAs($this->adminUser())
            ->put(route('admin.service-fees.update', $fee), [
                'service_type' => ServiceFee::CUSTOM, 'subcategory_id' => $fee->subcategory_id,
                'title' => 'Company Incorporation', 'amount_minor' => 104900, 'currency' => 'INR',
                'is_active' => true, 'featured_business' => true,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->seed(BusinessServiceSeeder::class);

        $catalogue = $this->getJson('/api/v1/apps/client/contacts')->assertOk()->json('data.custom_services');
        $featured = collect($catalogue)->where('featured_business', true);
        $this->assertCount(25, $featured);
        $updated = $featured->firstWhere('public_id', $fee->public_id);
        $this->assertSame('Company Incorporation', $updated['title']);
        $this->assertSame(104900, $updated['total_minor']);
    }

    public function test_free_chat_is_available_without_payment_and_rejects_a_second_open_request(): void
    {
        $customer = $this->userWithRoles();
        $area = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        Sanctum::actingAs($customer);
        $request = [
            'consultation_type_code' => 'chat', 'subcategory_id' => $area->id,
            'free_chat' => true, 'notes' => 'Can you help me get started?',
        ];
        $this->postJson('/api/v1/consultations/instant', $request, $this->idempotencyHeader())->assertCreated()
            ->assertJsonPath('data.total_minor', 0)
            ->assertJsonPath('data.free_chat', true)
            ->assertJsonPath('data.expected_duration_minutes', 15);
        $this->postJson('/api/v1/consultations/instant', $request, $this->idempotencyHeader())->assertConflict();
    }

    public function test_custom_service_uses_admin_form_price_and_lawyer_opt_in(): void
    {
        $lawyerUser = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $lawyer = $this->lawyerProfile($lawyerUser);
        $area = $this->expertiseFor($lawyer);
        $this->onlinePresence($lawyer);
        $admin = $this->adminUser();
        $this->actingAs($admin)->post(route('admin.service-fees.store'), [
            'service_type' => 'custom_service', 'subcategory_id' => $area->id,
            'title' => 'Family document review', 'description' => 'Review a family case document.',
            'amount_minor' => 60000, 'tax_minor' => 9900, 'platform_commission_minor' => 10000,
            'currency' => 'INR', 'is_active' => true, 'allow_upload' => true,
            'followup_limit' => 2, 'response_deadline_hours' => 24, 'delivery_deadline_hours' => 72,
            'fields' => [['label' => 'Case details', 'kind' => 'description', 'required' => true]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $fee = ServiceFee::query()->where('title', 'Family document review')->firstOrFail();
        $this->get(route('admin.service-fees.edit', $fee))->assertOk()
            ->assertSee('Allow document uploads')->assertSee('Case details')
            ->assertSee('Legal services · Explore Our Services')->assertSee('Business services · Carousel');
        $catalogue = $this->getJson('/api/v1/apps/client/contacts')->assertOk()->json('data.custom_services');
        $entry = collect($catalogue)->firstWhere('public_id', $fee->public_id);
        $this->assertSame('Case details', $entry['fields'][0]['label']);
        $this->assertTrue($entry['allow_upload']);

        $customer = $this->userWithRoles();
        $service = app(ConsultationService::class);
        $book = fn () => $service->createInstant($customer, [
            'custom_service' => $fee->public_id,
            'service_form_revision' => $fee->catalogueEntry()['form_revision'],
            'service_answers' => ['Review the attached draft.'],
        ]);
        $booking = $book();
        $this->assertTrue($booking->clientCanUpload());
        $fee->update(['metadata' => [...$fee->metadata, 'allow_upload' => false]]);
        $disabled = $book();
        $this->assertFalse($disabled->clientCanUpload());
        $this->assertTrue($booking->fresh()->clientCanUpload());
        $fee->update(['metadata' => [...$fee->metadata, 'allow_upload' => true]]);
        $this->assertSame(69900, $booking->total_minor);
        $this->assertSame(10000, $booking->platform_commission_minor);
        $this->assertStringContainsString('Review the attached draft.', $booking->metadata['notes']);
        $booking->update(['status' => 'awaiting_assignment']);
        $this->assertNull($service->assignNext($booking));

        Sanctum::actingAs($lawyerUser);
        $this->putJson('/api/v1/lawyer/offered-services', ['services' => [$fee->public_id]])->assertUnprocessable();
        $this->postJson('/api/v1/lawyer/offered-services/requests', ['service_key' => $fee->public_id])->assertOk();
        $request = LawyerServiceRequest::where('service_key', $fee->public_id)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.lawyer-service-requests.review', $request), ['decision' => 'approved'])->assertSessionHasNoErrors();
        Sanctum::actingAs($lawyerUser);
        $this->putJson('/api/v1/lawyer/offered-services', ['services' => [$fee->public_id]])->assertOk();
        $offered = $this->getJson('/api/v1/lawyer/offered-services')->assertOk()->json('data.services');
        $this->assertTrue(collect($offered)->firstWhere('public_id', $fee->public_id)['offered']);
        $booking = $book();
        $booking->update(['status' => 'awaiting_assignment']);
        $offer = $service->assignNext($booking);
        $this->assertSame($lawyer->id, $offer?->lawyer_profile_id);
        $service->respondOffer($lawyerUser, $booking->fresh(), $offer, 'accept', null);
        $booking->refresh();
        $attachment = Attachment::query()->create([
            'attachable_type' => $booking::class, 'attachable_id' => $booking->id,
            'uploaded_by' => $customer->id, 'original_file_name' => 'case.pdf',
            'purpose' => 'document_support', 'disk_path' => 'tests/case.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 100, 'checksum_sha256' => str_repeat('0', 64), 'scan_status' => 'clean', 'is_private' => true,
        ]);
        $service->sendMessage($customer, $booking, ['attachment_id' => $attachment->id]);
        for ($index = 0; $index < 21; $index++) {
            $service->sendMessage($index % 2 === 0 ? $lawyerUser : $customer, $booking, ['body' => 'Message '.$index]);
        }
        $path = '/api/v1/consultations/'.$booking->public_id;
        $this->postJson($path.'/order-actions', ['action' => 'request_documents', 'message' => 'Share the signed copy.'])
            ->assertOk()->assertJsonPath('data.requested_documents', 'Share the signed copy.');
        $this->getJson('/api/v1/consultations?view=orders&order_stage=waiting')->assertOk()
            ->assertJsonPath('data.data.0.public_id', $booking->public_id);
        $service->sendMessage($customer, $booking, ['attachment_id' => $attachment->id]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.requested_documents', null);
        $deliverable = $attachment->replicate(['public_id']);
        $deliverable->fill([
            'purpose' => 'service_deliverable', 'uploaded_by' => $lawyerUser->id,
            'original_file_name' => 'review.pdf', 'disk_path' => 'tests/review.pdf',
        ])->save();
        $this->postJson($path.'/order-actions', [
            'action' => 'deliver', 'message' => 'The review is complete.', 'attachment_id' => $deliverable->id,
        ])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.written_summary', 'The review is complete.');
        $this->getJson($path.'/order-files')->assertOk()->assertJsonFragment(['original_file_name' => 'case.pdf']);
        $this->getJson('/api/v1/consultations?view=orders&order_stage=delivered')->assertOk()
            ->assertJsonPath('data.data.0.public_id', $booking->public_id);
        $this->postJson($path.'/messages', ['body' => 'Closed reply'])->assertConflict();
        $this->getJson($path.'/messages?page=2')->assertOk()
            ->assertJsonFragment(['original_file_name' => 'case.pdf'])
            ->assertJsonStructure(['data' => ['data' => [['sent_at']]]]);
        $this->getJson($path.'/attachments/'.$attachment->id)->assertOk()->assertJsonStructure(['data' => ['url']]);
        $this->getJson('/api/v1/consultations?view=orders')->assertOk()->assertJsonPath('data.data.0.status', 'completed');
        Sanctum::actingAs($customer);
        $this->getJson($path.'/order-files')->assertOk()->assertJsonFragment(['original_file_name' => 'review.pdf']);
        $this->getJson($path.'/attachments/'.$deliverable->id)->assertOk()->assertJsonStructure(['data' => ['url']]);
    }

    public function test_document_review_page_bands_set_the_total_and_admin_margin(): void
    {
        $catalog = app(CatalogService::class);
        $customer = $this->userWithRoles();
        $type = $catalog->documentTypes()[0];
        $service = app(ConsultationService::class);
        $request = [
            'consultation_type_code' => 'chat', 'duration_minutes' => 15,
            'subcategory_id' => $type['subcategory_id'], 'document_type' => $type['name'],
        ];

        foreach ([9 => 39900, 10 => 69900, 20 => 69900, 21 => 99900] as $pages => $total) {
            $booking = $service->createInstant($customer, [...$request, 'document_pages' => $pages]);
            $this->assertSame($total, $booking->total_minor);
        }

        $this->actingAs($this->adminUser())->put(route('admin.apps.document-pricing'), [
            'bands' => [
                ['price' => 450, 'margin' => 25],
                ['price' => 700, 'margin' => 20],
                ['price' => 1000, 'margin' => 30],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $booking = $service->createInstant($customer, [...$request, 'document_pages' => 9]);
        $this->assertSame(45000, $booking->total_minor);
        $base = $booking->total_minor - $booking->tax_minor;
        $this->assertSame((int) round($base * .25), $booking->platform_commission_minor);
        $this->assertSame($base - $booking->platform_commission_minor, $booking->lawyer_payout_minor);
    }

    public function test_admin_controls_the_document_types_in_the_client_directory(): void
    {
        $area = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $this->actingAs($this->adminUser())->get(route('admin.apps.customisation', 'client'))
            ->assertOk()->assertSee('Add document type');
        $types = [
            ['name' => 'Lease review', 'subcategory_id' => $area->id],
            ['name' => 'Deed review', 'subcategory_id' => $area->id],
        ];
        $this->put(route('admin.apps.document-types'), ['types' => $types, 'type_count' => 2])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson('/api/v1/catalog/directory')->assertOk()->assertJsonPath('data.document_types', $types);
        $this->put(route('admin.apps.document-types'), ['type_count' => 0])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/catalog/directory')->assertOk()->assertJsonCount(0, 'data.document_types');
    }

    public function test_admin_can_add_disable_and_remove_a_lawyer_and_seed_demo_profiles(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.lawyers.create'))->assertOk();
        $this->post(route('admin.lawyers.store'), [
            'display_name' => 'New Review Lawyer',
            'email' => 'new-lawyer@example.test',
            'password' => 'ExamplePassword42!',
            'password_confirmation' => 'ExamplePassword42!',
            'subcategory_id' => ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail()->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $lawyer = LawyerProfile::query()->where('display_name', 'New Review Lawyer')->firstOrFail();
        $this->assertTrue($lawyer->user->hasRole('lawyer'));
        $this->assertFalse($lawyer->is_active);
        $this->get(route('admin.lawyers.show', $lawyer))->assertOk()->assertSee('Disable lawyer');
        $this->patch(route('admin.lawyers.account-status', $lawyer), ['active' => false])->assertRedirect();
        $this->assertSame('suspended', $lawyer->user->fresh()->status);
        $this->patch(route('admin.lawyers.account-status', $lawyer), ['active' => true])->assertRedirect();
        $this->assertSame('active', $lawyer->user->fresh()->status);
        $this->delete(route('admin.lawyers.destroy', $lawyer))->assertRedirect(route('admin.lawyers.index'));
        $this->assertSoftDeleted($lawyer);

        $this->post(route('admin.lawyers.demo'))->assertRedirect();
        $this->post(route('admin.lawyers.demo'))->assertRedirect();
        $this->assertSame(3, LawyerProfile::query()->where('display_name', 'like', 'Demo · %')
            ->where('is_active', false)->whereHas('user', fn ($query) => $query->where('status', 'suspended'))->count());
    }

    public function test_free_questions_show_the_full_question_and_all_answers(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer);
        $question = DB::table('community_posts')->insertGetId([
            'user_id' => $customer->id, 'section' => 'advice', 'title' => 'Question about a contract',
            'body' => 'Full contract question', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('community_responses')->insert([
            ['post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'First answer', 'created_at' => now()],
            ['post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'Second answer', 'created_at' => now()],
        ]);
        $this->actingAs($this->adminUser())->get(route('admin.free-questions.index'))
            ->assertOk()->assertSee('Question about a contract')->assertSee('2 answers');
        $this->get(route('admin.free-questions.show', $question))->assertOk()
            ->assertSee('Full contract question')->assertSee('First answer')->assertSee('Second answer');
    }

    public function test_base_prices_reach_quotes_and_preserve_a_lawyers_custom_price(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $subcategory = $this->expertiseFor($lawyer);
        $prices = [
            'chat' => [15 => 699, 30 => 1399, 45 => 2099],
            'voice' => [15 => 810, 30 => 1610, 45 => 2410],
            'video' => [15 => 1100, 30 => 2200, 45 => 3300],
        ];

        $this->actingAs($admin)->get(route('admin.pricing.base'))->assertOk()->assertSee('Audio call');
        $this->put(route('admin.pricing.base.update'), ['prices' => $prices])->assertRedirect()->assertSessionHasNoErrors();
        $pricing = app(PricingService::class);
        $this->assertSame(81000, $pricing->quote($customer, 'voice', $subcategory->id, 15, $lawyer->id)->base_minor);
        $this->assertSame(330000, $pricing->quote($customer, 'video', $subcategory->id, 45)->base_minor);

        PriceRule::query()->create([
            'scope_type' => 'lawyer', 'scope_id' => $lawyer->id,
            'consultation_type_id' => ConsultationType::query()->where('code', 'voice')->firstOrFail()->id,
            'duration_minutes' => 15, 'amount_minor' => 95000, 'currency' => 'INR',
            'effective_from' => now()->subMinute(), 'is_active' => true,
        ]);
        $this->assertSame(95000, $pricing->quote($customer, 'voice', $subcategory->id, 15, $lawyer->id)->base_minor);
    }

    public function test_instant_fee_applies_to_preview_and_booking_only_for_the_configured_session(): void
    {
        $customer = $this->userWithRoles();
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $prices = array_fill_keys(['chat', 'voice', 'video'], [15 => 699, 30 => 1399, 45 => 2099]);
        $this->actingAs($this->adminUser())->put(route('admin.pricing.base.update'), [
            'prices' => $prices,
            'instant' => ['voice' => [15 => '525.50']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('admin.pricing.base'))->assertOk()->assertSee('525.50');

        Sanctum::actingAs($customer);
        $session = ['consultation_type_code' => 'voice', 'subcategory_id' => $subcategory->id, 'duration_minutes' => 15];
        $preview = $this->postJson('/api/v1/pricing/quote', [...$session, 'instant' => true])
            ->assertOk()->assertJsonPath('data.base_minor', 52550);
        $booking = app(ConsultationService::class)->createInstant($customer, $session);
        $this->assertSame($preview->json('data.total_minor'), $booking->total_minor);
        $this->postJson('/api/v1/pricing/quote', $session)->assertOk()->assertJsonPath('data.base_minor', 69900);
        $this->postJson('/api/v1/pricing/quote', [...$session, 'instant' => true, 'duration_minutes' => 30])
            ->assertOk()->assertJsonPath('data.base_minor', 139900);
    }

    public function test_all_orders_includes_unpaid_services_and_filters_by_ist_and_service(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $area = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();
        $booking = app(ConsultationService::class)->createInstant($customer, [
            'consultation_type_code' => 'chat', 'subcategory_id' => $area->id, 'duration_minutes' => 15,
        ]);
        $first = ServiceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_type' => 'written_advice',
            'status' => ServiceOrder::STATUS_PENDING_PAYMENT, 'created_at' => '2026-12-20 08:30:00+00',
        ]);
        $second = ServiceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_type' => 'written_advice',
            'status' => ServiceOrder::STATUS_PENDING_PAYMENT, 'created_at' => '2026-12-20 10:30:00+00',
        ]);
        $path = route('admin.orders.index');
        $this->actingAs($customer)->get($path)->assertForbidden();
        $this->actingAs($this->adminUser())->get($path)->assertOk()
            ->assertSee($booking->public_id)->assertSee($first->public_id);
        $this->get($path.'?'.http_build_query(['service' => 'written_advice', 'sort' => 'oldest']))
            ->assertOk()->assertSeeInOrder([$first->public_id, $second->public_id])->assertDontSee($booking->public_id);
        $this->get($path.'?'.http_build_query(['from' => '2026-12-20T13:59', 'to' => '2026-12-20T14:00']))
            ->assertOk()->assertSee($first->public_id)->assertDontSee($second->public_id);
        $this->get(route('admin.orders.service', $first))->assertOk()->assertSee($first->public_id);
    }

    public function test_admin_can_find_and_replace_the_lawyer_on_a_paid_written_order(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $first = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $second = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $subcategory = $this->expertiseFor($first);
        $this->expertiseFor($second);

        $order = ServiceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_type' => 'written_advice', 'status' => ServiceOrder::STATUS_PAID,
        ]);
        $advice = WrittenAdviceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_order_id' => $order->id,
            'category_id' => $subcategory->category_id, 'subcategory_id' => $subcategory->id,
            'lawyer_profile_id' => null, 'status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER,
        ]);
        $payment = Payment::query()->create([
            'customer_id' => $customer->id, 'service_order_id' => $order->id,
            'amount_minor' => 49900, 'total_minor' => 49900, 'currency' => 'INR',
            'provider' => 'manual', 'provider_payment_id' => 'paid-order-test', 'status' => 'captured', 'captured_at' => now(),
        ]);

        $this->actingAs($this->adminUser())->get(route('admin.paid-orders.index'))
            ->assertOk()->assertSee($order->public_id);
        $this->get(route('admin.paid-orders.show', $payment))->assertOk()->assertSee('Assign lawyer')->assertSee('Issue refund');
        $this->post(route('admin.paid-orders.assign', $payment), ['lawyer_profile_id' => $first->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($first->id, $advice->fresh()->lawyer_profile_id);
        $this->post(route('admin.paid-orders.assign', $payment), ['lawyer_profile_id' => $second->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($second->id, $advice->fresh()->lawyer_profile_id);

        $this->post(route('admin.paid-orders.close', $payment), ['reason' => 'Client requested closure.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(WrittenAdviceOrder::STATUS_REFUNDED, $advice->fresh()->status);
        $this->assertSame('refunded', $payment->fresh()->status);
    }
}
