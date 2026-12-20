<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HomepageBanner;
use App\Models\ServiceFee;
use App\Models\SystemSetting;
use App\Services\CatalogService;
use App\Services\ConsultationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    public function test_customer_can_register_and_sign_in_by_username_on_the_website(): void
    {
        $this->seed();
        $this->get(route('website.customer.register'))->assertOk()->assertSee('Create your account');
        $this->post(route('website.customer.register.store'), [
            'name' => 'Website Customer', 'username' => 'website_client',
            'email' => 'website-client@example.test', 'phone_e164' => '+919876543213',
            'password' => 'WebsiteClient123', 'password_confirmation' => 'WebsiteClient123',
        ])->assertRedirect(route('website.customer.login'))->assertSessionHasNoErrors();
        $this->post(route('website.sign-in'), ['identity' => 'WEBSITE_CLIENT', 'password' => 'WebsiteClient123'])
            ->assertRedirect(route('website.ask'));
        $this->assertAuthenticated('customer-web');
    }

    public function test_lawyer_can_register_from_the_website(): void
    {
        $this->seed();
        $this->get('/')->assertOk()->assertSee(route('website.lawyer.register'));
        $this->get(route('website.lawyer.register'))->assertOk()->assertSee('Create lawyer account');
        $this->post(route('website.lawyer.register.store'), [
            'name' => 'Website Lawyer',
            'display_name' => 'Website Advocate',
            'email' => 'website-lawyer@example.test',
            'password' => 'LawyerSignUp123',
            'password_confirmation' => 'LawyerSignUp123',
        ])->assertRedirect(route('website.lawyer.register'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'website-lawyer@example.test', 'account_type' => 'lawyer']);
        $this->assertDatabaseHas('lawyer_profiles', ['display_name' => 'Website Advocate', 'verification_status' => 'draft', 'is_active' => false]);
    }

    public function test_public_home_and_app_handoff_are_accessible(): void
    {
        $this->get('/')->assertOk()->assertSee('Human answers.');
        $this->get('/en')->assertOk()->assertSee(route('website.lawyers'));

        config(['app.customer_app_url' => 'https://example.test/client']);
        $this->get(route('website.app', ['service' => 'review']))
            ->assertRedirect(route('website.service', 'review'));
        $this->get(route('website.app', ['service' => 'consultation', 'mode' => 'video']))
            ->assertOk()
            ->assertSee('Video consultations')
            ->assertSee('https://example.test/client');
    }

    public function test_home_carousel_prioritizes_live_advocates_and_keeps_the_offline_directory(): void
    {
        $this->seed();
        $live = $this->lawyerProfile($this->userWithRoles(['lawyer']), ['display_name' => 'Live Advocate']);
        $offline = $this->lawyerProfile($this->userWithRoles(['lawyer']), ['display_name' => 'Directory Advocate']);
        $unapproved = $this->lawyerProfile($this->userWithRoles(['lawyer']), [
            'display_name' => 'Unapproved Advocate', 'verification_status' => 'draft',
        ]);
        $presence = $this->onlinePresence($live);
        $this->onlinePresence($unapproved);
        config(['app.customer_app_url' => 'https://example.test/client']);

        $this->get('/')->assertOk()
            ->assertSee('Advocates online now')->assertSeeInOrder([$live->display_name, $offline->display_name])
            ->assertDontSee($unapproved->display_name)->assertSee('Free questions and answers')
            ->assertSee('Download the LawQik app')->assertSee('https://example.test/client');

        $presence->update(['last_seen_at' => now()->subMinutes(10)]);
        $this->get(route('website.home.advocates'))->assertOk()->assertSee('Meet our advocates')
            ->assertSee($live->display_name)->assertSee($offline->display_name)->assertDontSee('Online now');
    }

    public function test_service_menu_pages_explain_the_service_before_sign_in(): void
    {
        $this->get(route('website.service', 'contract'))->assertOk()
            ->assertSee('What to prepare')->assertSee('Share the current version')
            ->assertSee(route('website.customer.login', ['next' => 'contract']));
    }

    public function test_directory_respects_practice_area_mode_and_profile_visibility(): void
    {
        $this->seed();

        $lawyer = $this->lawyerProfile($this->userWithRoles(['lawyer']), [
            'display_name' => 'Public Directory Advocate',
            'consultation_modes' => ['chat'],
            'public_phone' => '+919912345678',
            'practice_courts' => ['high'],
        ]);
        $expertise = $this->expertiseFor($lawyer);
        $this->onlinePresence($lawyer);
        $hidden = $this->lawyerProfile($this->userWithRoles(['lawyer']), [
            'display_name' => 'Hidden Directory Advocate',
            'is_active' => false,
        ]);

        $this->get(route('website.lawyers', [
            'q' => $expertise->name, 'mode' => 'chat', 'court' => 'high', 'online_only' => 1,
        ]))
            ->assertOk()
            ->assertSee('Public Directory Advocate')
            ->assertDontSee('Hidden Directory Advocate');

        $this->get(route('website.lawyers', ['q' => 'Public Directory Advocate', 'mode' => 'video']))
            ->assertOk()
            ->assertSee('No lawyers match these filters');

        $this->get(route('website.lawyer', $lawyer->id))
            ->assertOk()
            ->assertSee('Chat online')
            ->assertSee('Online now')
            ->assertSee('High Court')
            ->assertSee('+919912345678')
            ->assertDontSee(route('website.app', ['service' => 'consultation', 'lawyer' => $lawyer->display_name, 'mode' => 'video']));

        $this->get(route('website.lawyer', $hidden->id))->assertNotFound();
    }

    public function test_only_a_signed_in_customer_can_submit_a_community_question(): void
    {
        $this->seed();
        $customer = $this->userWithRoles(['customer'], ['email' => 'website-customer@example.test']);
        $post = [
            'title' => 'Website test question',
            'body' => 'This is isolated test content.',
            'category' => 'Property',
        ];

        $this->post(route('website.ask.store'), $post)->assertRedirect(route('website.ask'));
        $this->assertDatabaseMissing('community_posts', ['title' => $post['title']]);

        $this->post(route('website.sign-in'), [
            'identity' => $customer->email,
            'password' => 'password',
        ])->assertRedirect(route('website.ask'));
        $this->assertAuthenticatedAs($customer, 'customer-web');
        $this->assertGuest('web');

        $this->post(route('website.ask.store'), $post)
            ->assertRedirect(route('website.ask'))
            ->assertSessionHas('question_posted');

        $this->assertDatabaseHas('community_posts', [
            ...$post,
            'user_id' => $customer->id,
            'section' => 'advice',
        ]);

        $this->post(route('website.sign-out'))->assertRedirect(route('website.ask'));
        $this->assertGuest('customer-web');
    }

    public function test_guests_can_read_public_answers_without_seeing_private_customer_identity(): void
    {
        $this->seed();
        $customer = $this->userWithRoles(['customer'], ['name' => 'Private Customer Identity']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer, ['display_name' => 'Public Answer Advocate']);
        $question = DB::table('community_posts')->insertGetId([
            'user_id' => $customer->id, 'title' => 'Public tenancy question', 'body' => 'Public question text',
            'section' => 'advice', 'category' => 'Property', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('community_responses')->insert([
            'post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'A public advocate answer',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('website.questions', ['q' => 'tenancy']))
            ->assertOk()->assertSee('Public tenancy question')->assertSee('1 answer');
        $this->get(route('website.question', $question))
            ->assertOk()->assertSee('A public advocate answer')->assertSee('Public Answer Advocate')
            ->assertDontSee('Private Customer Identity');
        $this->get('/')->assertOk()->assertSee('A public advocate answer')
            ->assertDontSee('Private Customer Identity');

        DB::table('community_posts')->where('id', $question)->update(['hidden_at' => now()]);
        $this->get(route('website.question', $question))->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('A public advocate answer');
        $this->actingAs($this->userWithRoles(['customer']), 'customer-web')
            ->get(route('website.question', ['question' => $question, 'mine' => 1]))->assertNotFound();
        $this->actingAs($customer, 'customer-web')->get(route('website.questions', ['mine' => 1]))
            ->assertOk()->assertSee('Public tenancy question');
        $this->get(route('website.question', ['question' => $question, 'mine' => 1]))
            ->assertOk()->assertSee('A public advocate answer')->assertSee('hidden from the public list');
    }

    public function test_website_orders_share_custom_services_and_document_review_with_the_app(): void
    {
        $this->seed();
        Storage::fake('private');
        $customer = $this->userWithRoles();
        $other = $this->userWithRoles();
        $documentType = app(CatalogService::class)->documentTypes()[0];
        $customService = ServiceFee::query()->create([
            'service_type' => ServiceFee::CUSTOM,
            'subcategory_id' => $documentType['subcategory_id'],
            'title' => 'Specialist review',
            'description' => 'Get help with project documents.',
            'amount_minor' => 50000,
            'total_minor' => 50000,
            'currency' => 'INR',
            'is_active' => true,
            'metadata' => ['allow_upload' => true, 'fields' => [
                ['label' => 'Project description', 'kind' => 'description', 'required' => true],
            ]],
        ]);

        $this->actingAs($customer, 'customer-web');
        $this->get(route('website.services'))->assertOk()->assertSee('Specialist review');
        $this->get(route('website.search', ['q' => 'Specialist review']))
            ->assertOk()->assertSee('Specialist review')->assertViewHas('results', fn ($results) => $results->count() === 1);
        $form = $this->get(route('website.service', $customService->public_id))
            ->assertOk()->assertSee('Project description')->assertSee('Attach a document')->viewData('custom');
        $custom = $this->postJson('/customer/data/chat', [
            'consultation_type_code' => 'chat',
            'subcategory_id' => $documentType['subcategory_id'],
            'custom_service' => $customService->public_id,
            'service_form_revision' => $form['form_revision'],
            'service_answers' => ['Review my agreement.'],
        ], $this->idempotencyHeader())->assertCreated()->assertJsonPath('data.total_minor', 50000)->json('data');
        $this->post('/customer/data/chat/'.$custom['public_id'].'/attachments', [
            'purpose' => 'document_support',
            'file' => UploadedFile::fake()->create('project.pdf', 15, 'application/pdf'),
        ], ['Accept' => 'application/json', ...$this->idempotencyHeader()])
            ->assertCreated()->assertJsonPath('data.original_file_name', 'project.pdf');

        SystemSetting::query()->updateOrCreate(['key' => 'app.client.document_review_pricing'], [
            'value' => [
                ['price_minor' => 43500, 'margin_bps' => 2000],
                ['price_minor' => 69900, 'margin_bps' => 2000],
                ['price_minor' => 99900, 'margin_bps' => 2000],
            ],
        ]);
        $this->get(route('website.service', 'review'))->assertOk()->assertSee($documentType['name'])->assertSee('435.00');
        $reviewData = [
            'consultation_type_code' => 'chat',
            'subcategory_id' => $documentType['subcategory_id'],
            'document_type' => $documentType['name'],
            'document_pages' => 9,
        ];
        $review = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/consultations/instant', $reviewData, $this->idempotencyHeader())
            ->assertCreated()->assertJsonPath('data.total_minor', 43500)->json('data');
        $otherReview = app(ConsultationService::class)->createInstant($other, $reviewData);
        $this->getJson('/customer/data/chat?view=orders')
            ->assertOk()->assertJsonPath('data.meta.total', 2)
            ->assertJsonFragment(['public_id' => $review['public_id'], 'total_minor' => 43500])
            ->assertJsonFragment(['public_id' => $custom['public_id']])
            ->assertJsonMissing(['public_id' => $otherReview->public_id]);
        $this->getJson('/customer/data/chat/'.$otherReview->public_id)->assertNotFound();

        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/consultations/'.$custom['public_id'])
            ->assertOk()->assertJsonPath('data.service_title', 'Specialist review');
        $this->getJson('/api/v1/consultations/'.$custom['public_id'].'/order-files')
            ->assertOk()->assertJsonFragment(['original_file_name' => 'project.pdf']);
    }

    public function test_website_account_updates_the_app_customer_profile(): void
    {
        $this->seed();
        $customer = $this->userWithRoles();
        $this->get(route('website.account'))
            ->assertRedirect(route('website.customer.login', ['next' => 'account']));
        $this->actingAs($customer, 'customer-web');
        $this->get(route('website.account'))->assertOk()->assertSee($customer->email);
        $this->put(route('website.account.update'), ['address' => 'Shared customer address'])
            ->assertRedirect(route('website.account'))->assertSessionHasNoErrors();
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/customer/profile')
            ->assertOk()->assertJsonPath('data.address', 'Shared customer address');
    }

    public function test_web_customer_can_create_a_chat_order_and_cannot_start_a_call_or_confirm_a_manual_payment(): void
    {
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
        $customer = $this->userWithRoles();
        $lawyer = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $topic = $this->expertiseFor($lawyer);
        $chat = ['consultation_type_code' => 'chat', 'subcategory_id' => $topic->id, 'duration_minutes' => 15];

        $this->postJson('/customer/data/chat', $chat)->assertUnauthorized();
        $this->get(route('website.service', 'voice'))
            ->assertRedirect(route('website.app', ['service' => 'consultation', 'mode' => 'voice']));

        $this->actingAs($customer, 'customer-web');
        $this->postJson('/customer/data/chat', array_replace($chat, ['consultation_type_code' => 'video']), $this->idempotencyHeader())->assertForbidden();
        $consultation = $this->postJson('/customer/data/chat', $chat, $this->idempotencyHeader())
            ->assertCreated()->assertJsonPath('data.type.code', 'chat')->json('data');
        $this->getJson('/customer/data/chat/'.$consultation['public_id'].'/messages')->assertOk();
        $payment = $this->postJson('/customer/data/chat/payment', ['consultation_id' => $consultation['id']], $this->idempotencyHeader())
            ->assertCreated()->assertJsonPath('data.checkout.type', 'manual')->json('data.payment.public_id');
        $this->postJson('/customer/data/payments/'.$payment.'/verify', ['provider_payment_id' => 'unverified'])->assertForbidden();
        $this->assertDatabaseHas('payments', ['public_id' => $payment, 'status' => 'pending']);
    }

    public function test_signed_in_website_customer_can_create_and_reopen_paid_service_orders(): void
    {
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
        Storage::fake('private');
        $customer = $this->userWithRoles();
        $topic = $this->expertiseFor($this->lawyerProfile($this->userWithRoles(['lawyer'])));
        $this->actingAs($customer, 'customer-web');
        $this->get(route('website.service', 'advice'))->assertOk()->assertSee('Review price and continue');

        $this->postJson('/customer/data/written-advice/orders', [
            'subcategory_id' => $topic->id, 'subject' => 'Written advice test', 'question' => 'Please review my question.',
        ], $this->idempotencyHeader())->assertCreated()->assertJsonPath('data.checkout.type', 'manual');

        $draft = $this->postJson('/customer/data/drafting/orders', [
            'draft_type' => 'rental_agreement', 'inputs' => ['details' => 'Test drafting requirements'],
        ], $this->idempotencyHeader())->assertCreated()->json('data');

        $uploaded = $this->post('/customer/data/document-analysis/documents', [
            'file' => UploadedFile::fake()->create('agreement.pdf', 15, 'application/pdf'),
        ], ['Accept' => 'application/json', ...$this->idempotencyHeader()])->assertCreated()->json('data.public_id');

        $this->postJson('/customer/data/document-analysis/orders', [
            'attachment_public_id' => $uploaded, 'lawyer_review_requested' => true,
        ], $this->idempotencyHeader())->assertCreated()->assertJsonPath('data.document_analysis_order.lawyer_review_requested', true);

        $this->getJson('/customer/data/service-orders')->assertOk()->assertJsonCount(3, 'data.data');
        $this->postJson('/customer/data/service-orders/'.$draft['service_order']['public_id'].'/payment', [], $this->idempotencyHeader())
            ->assertCreated()->assertJsonPath('data.payment.public_id', $draft['payment']['public_id']);
        $this->actingAs($this->userWithRoles(), 'customer-web')
            ->postJson('/customer/data/service-orders/'.$draft['service_order']['public_id'].'/payment', [], $this->idempotencyHeader())
            ->assertForbidden();
    }

    public function test_website_hero_and_banners_use_active_website_placements(): void
    {
        foreach ([
            ['website_hero', '/hero-current.jpg', true, null],
            ['website_banner', '/banner-current.jpg', true, null],
            ['website_banner', '/banner-future.jpg', true, now()->addDay()],
            ['website_banner', '/banner-disabled.jpg', false, null],
            ['home', '/banner-app-only.jpg', true, null],
        ] as [$placement, $image, $active, $start]) {
            HomepageBanner::query()->create([
                'title' => 'Test website image', 'placement' => $placement, 'image_url' => $image,
                'is_active' => $active, 'sort_order' => 1, 'starts_at' => $start,
            ]);
        }

        $this->get('/en')->assertOk()->assertSee('/hero-current.jpg')->assertSee('/banner-current.jpg')
            ->assertDontSee('/banner-future.jpg')->assertDontSee('/banner-disabled.jpg')->assertDontSee('/banner-app-only.jpg');
    }
}
