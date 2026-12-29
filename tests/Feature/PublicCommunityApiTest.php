<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

class PublicCommunityApiTest extends AdminTestCase
{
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
