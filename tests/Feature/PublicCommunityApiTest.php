<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DispatchNotification;
use App\Models\Notification;
use App\Services\FirebasePushService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

class PublicCommunityApiTest extends AdminTestCase
{
    public function test_lawyers_can_publish_and_edit_only_their_own_public_answer(): void
    {
        Queue::fake();
        $customer = $this->userWithRoles(['customer']);
        $author = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $other = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($author);
        $this->lawyerProfile($other);
        $post = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/community/questions', [
            'title' => 'Question about my agreement', 'body' => 'Which documents should I bring for a review?',
        ])->assertCreated()->json('data.id');
        $url = "/api/v1/community/posts/$post/answer";
        $this->putJson($url, ['body' => 'No'])->assertForbidden();
        $id = $this->actingAs($author, 'sanctum')->putJson($url, ['body' => 'First version'])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/community/posts?section=advice')->assertJsonPath('data.data.0.my_answer', 'First version');
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/community/posts?section=advice')->assertJsonPath('data.data.0.my_answer', null);
        $this->putJson($url, ['body' => 'Second lawyer'])->assertCreated();
        $this->actingAs($author, 'sanctum')->putJson($url, ['body' => 'Revision'])->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson("/api/v1/community/public-posts/$post")->assertOk()
            ->assertJsonCount(2, 'data.answers')->assertSee('Revision')->assertSee('Second lawyer')->assertDontSee('First version');
    }

    public function test_public_code_search_only_returns_published_bns_and_bnss_sections(): void
    {
        $user = $this->userWithRoles(['customer']);
        foreach (['BNS', 'BNSS', 'BSA'] as $act) {
            DB::table('community_posts')->insert(['user_id' => $user->id, 'section' => 'codes', 'title' => $act.' Section 9876', 'body' => 'SampleSearchFixture']);
        }
        DB::table('community_posts')->insert(['user_id' => $user->id, 'section' => 'codes', 'title' => 'BNS Section 9877', 'body' => 'SampleSearchFixture', 'hidden_at' => now()]);
        $index = $this->getJson('/api/v1/community/code-index')->assertOk()->json('data');
        $this->assertContains('BNSS Section 9876', $index);
        $this->assertNotContains('BNS Section 9877', $index);
        $this->assertNotContains('BSA Section 9876', $index);
        $this->getJson('/api/v1/community/codes/bns/9876')->assertOk()->assertJsonPath('data.body', 'SampleSearchFixture');
        $this->getJson('/api/v1/community/codes/bns/9877')->assertNotFound();
        $this->getJson('/api/v1/community/codes/bsa/9876')->assertNotFound();
        $this->getJson('/api/v1/community/codes?q=9876')->assertOk()->assertJsonCount(2, 'data.sections');
        $this->getJson('/api/v1/community/codes?q=samplesearchfixture&act=BNS')->assertOk()->assertJsonCount(1, 'data.sections')->assertJsonPath('data.sections.0.title', 'BNS Section 9876');
        $this->getJson('/api/v1/community/codes?q=9877')->assertOk()->assertJsonCount(0, 'data.sections');
    }

    public function test_examples_are_not_searchable_or_bookable_lawyer_accounts(): void
    {
        $guide = $this->getJson('/api/v1/community/question-guide')->assertOk()->assertJsonCount(10, 'data.sample_lawyers');
        $sample = $guide->json('data.sample_lawyers.0');
        $this->assertSame(['name', 'practice', 'city'], array_keys($sample));
        $this->assertDatabaseMissing('lawyer_profiles', ['display_name' => $sample['name']]);
        $this->getJson('/api/v1/lawyers/search?search='.urlencode($sample['name']))->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_answer_notification_includes_the_reply_only_for_its_verified_owner(): void
    {
        Queue::fake();
        config(['mail.default' => 'test_answers', 'mail.mailers.test_answers' => ['transport' => 'array']]);
        $customer = $this->userWithRoles(['customer'], ['email_verified_at' => now()]);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer);
        $post = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/community/questions', [
            'title' => 'Example rental question', 'body' => 'What documents should I bring to a consultation?',
        ])->assertCreated()->json('data.id');
        $this->actingAs($lawyer, 'sanctum')->postJson("/api/v1/community/posts/$post/responses", [
            'body' => 'Bring a copy of your rental agreement.',
        ])->assertCreated();
        $rows = Notification::where('user_id', $customer->id)->where('event_type', 'community.answer')->get();
        $this->assertEqualsCanonicalizing(['email', 'in_app'], $rows->pluck('channel')->all());
        $mail = $rows->firstWhere('channel', 'email');
        (new DispatchNotification($mail->id))->handle(app(FirebasePushService::class));
        $sent = Mail::mailer('test_answers')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($customer->email, $sent->getTo()[0]->getAddress());
        $this->assertStringContainsString('Bring a copy of your rental agreement.', $sent->getTextBody());
        $customer->email_verified_at = null;
        app(NotificationService::class)->questionAnswered($customer, $post, $mail->data['answer_id']);
        $this->assertSame(1, Notification::where('user_id', $customer->id)->where('channel', 'email')->count());
    }

    public function test_guests_can_read_public_questions_without_customer_identity(): void
    {
        $customer = $this->userWithRoles(['customer'], [
            'name' => 'Private Customer Identity',
            'email' => 'private-questioner@example.test',
        ]);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $profile = $this->lawyerProfile($lawyer, ['display_name' => 'Public Answer Advocate']);
        $pendingLawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($pendingLawyer, ['display_name' => 'Pending Advocate', 'verification_status' => 'submitted']);
        $inactiveLawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($inactiveLawyer, ['display_name' => 'Inactive Advocate', 'is_active' => false]);

        $question = DB::table('community_posts')->insertGetId([
            'user_id' => $customer->id,
            'title' => 'Public tenancy question',
            'public_name' => 'Reader',
            'public_state' => 'Kerala',
            'body' => 'Public question text',
            'section' => 'advice',
            'category' => 'Property',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('community_responses')->insert([
            ['post_id' => $question, 'user_id' => $pendingLawyer->id, 'body' => 'Pending answer', 'created_at' => now(), 'updated_at' => now()],
            ['post_id' => $question, 'user_id' => $inactiveLawyer->id, 'body' => 'Inactive answer', 'created_at' => now(), 'updated_at' => now()],
            ['post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'A public advocate answer', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->getJson('/api/v1/community/public-posts?category=Property&q=tenancy')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $question)
            ->assertJsonPath('data.data.0.title', 'Public tenancy question')
            ->assertJsonPath('data.data.0.response_count', 1)
            ->assertJsonPath('data.data.0.answer_author', 'Public Answer Advocate')
            ->assertJsonPath('data.data.0.answer_body', 'A public advocate answer');

        DB::table('community_posts')->insert([
            'user_id' => $customer->id, 'title' => 'Second tenancy question', 'body' => 'Question text',
            'section' => 'advice', 'category' => 'Bail', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['replies', 'oldest'] as $sort) {
            $this->getJson('/api/v1/community/public-posts?q=tenancy&per_page=1&sort='.$sort)
                ->assertOk()->assertJsonPath('data.data.0.public_name', 'Reader')
                ->assertJsonPath('data.data.0.public_state', 'Kerala');
        }
        $this->getJson('/api/v1/community/public-posts?q=tenancy&status=Unanswered&category=Bail')
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.response_count', 0);

        $post = $response->json('data.data.0');
        $this->assertNotNull($post['answered_at']);
        $this->assertArrayNotHasKey('author', $post);
        $this->assertArrayNotHasKey('user_id', $post);
        $response->assertDontSee('Private Customer Identity')
            ->assertDontSee('private-questioner@example.test')
            ->assertDontSee('Pending Advocate')
            ->assertDontSee('Inactive Advocate');

        $detail = $this->getJson('/api/v1/community/public-posts/'.$question)
            ->assertOk()
            ->assertJsonPath('data.id', $question)
            ->assertJsonPath('data.response_count', 1)
            ->assertJsonCount(1, 'data.answers')
            ->assertJsonPath('data.answers.0.advocate', 'Public Answer Advocate')
            ->assertJsonPath('data.answers.0.body', 'A public advocate answer')
            ->assertJsonPath('data.answers.0.lawyer_profile_id', $profile->id);
        $detail->assertDontSee('Private Customer Identity')
            ->assertDontSee('private-questioner@example.test')
            ->assertDontSee('Pending Advocate')
            ->assertDontSee('Inactive Advocate');
    }

    public function test_hidden_preview_and_non_advice_posts_are_not_public(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer, ['display_name' => 'Public Answer Advocate']);

        $ids = [];
        foreach ([
            'hidden' => ['hidden_at' => now()],
            'preview' => ['demo_key' => 'community-preview-1'],
            'news' => ['section' => 'news'],
        ] as $key => $overrides) {
            $ids[$key] = DB::table('community_posts')->insertGetId(array_merge([
                'user_id' => $customer->id,
                'title' => 'Question '.$key,
                'body' => 'Body '.$key,
                'section' => 'advice',
                'category' => 'Other',
                'created_at' => now(),
                'updated_at' => now(),
            ], $overrides));
            DB::table('community_responses')->insert([
                'post_id' => $ids[$key],
                'user_id' => $lawyer->id,
                'body' => 'Answer '.$key,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->getJson('/api/v1/community/public-posts')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/v1/community/public-posts?answered=1')->assertOk()->assertJsonCount(0, 'data.data');
        foreach ($ids as $id) {
            $this->getJson('/api/v1/community/public-posts/'.$id)->assertNotFound();
        }
        $this->getJson('/api/v1/community/public-posts/999999')->assertNotFound();
    }

    public function test_answered_filter_orders_by_latest_public_answer_and_paginates(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer, ['display_name' => 'Public Answer Advocate']);

        $createPost = fn (string $title): int => DB::table('community_posts')->insertGetId([
            'user_id' => $customer->id,
            'title' => $title,
            'body' => 'Body for '.$title,
            'section' => 'advice',
            'category' => 'Civil',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $older = $createPost('Older answered question');
        $newer = $createPost('Newer answered question');
        $unanswered = $createPost('Unanswered question');

        DB::table('community_responses')->insert([
            ['post_id' => $older, 'user_id' => $lawyer->id, 'body' => 'Older answer', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()],
            ['post_id' => $newer, 'user_id' => $lawyer->id, 'body' => 'Newer answer', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->getJson('/api/v1/community/public-posts')
            ->assertOk()
            ->assertJsonCount(3, 'data.data')
            ->assertJsonPath('data.data.0.id', $unanswered)
            ->assertJsonPath('data.data.0.response_count', 0)
            ->assertJsonPath('data.data.0.answer_author', null)
            ->assertJsonPath('data.data.0.answer_body', null);

        $this->getJson('/api/v1/community/public-posts?answered=1&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $newer)
            ->assertJsonPath('data.data.0.answer_body', 'Newer answer');
        $firstPage = $this->getJson('/api/v1/community/public-posts?answered=1&per_page=1');
        $this->assertNotNull($firstPage->json('data.next_page_url'));

        $this->getJson('/api/v1/community/public-posts?answered=1&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $older);

        $this->getJson('/api/v1/community/public-posts?q=unanswered')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $unanswered);
    }
}
