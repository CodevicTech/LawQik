<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

class CommunityPublicationTest extends AdminTestCase
{
    public function test_admin_can_upload_a_cover_image_with_an_article(): void
    {
        Storage::fake('object');
        $cover = UploadedFile::fake()->createWithContent(
            'cover.png',
            file_get_contents(public_path('demo/banners/first-offer.png')),
        );

        $this->actingAs($this->adminUser())->post(route('admin.publications.store'), [
            'section' => 'news',
            'title' => 'News with cover',
            'body' => 'Announcement',
            'cover_image' => $cover,
        ])->assertSessionHasNoErrors()->assertRedirect();

        Storage::disk('object')->assertExists('banners/'.$cover->hashName());
        $this->assertDatabaseHas('community_posts', [
            'title' => 'News with cover',
            'cover_url' => Storage::disk('object')->url('banners/'.$cover->hashName()),
        ]);
    }

    public function test_clients_ask_free_questions_and_lawyers_answer(): void
    {
        $client = $this->userWithRoles();
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        Sanctum::actingAs($client);
        $question = $this->postJson('/api/v1/community/questions', ['title' => 'Lease renewal', 'body' => 'What records should I keep?', 'category' => 'Civil'])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/v1/community/posts?section=advice&status=Unanswered&q=Lease')
            ->assertOk()->assertJsonPath('data.data.0.category', 'Civil')
            ->assertJsonPath('data.data.0.author', 'Anonymous');
        $path = "/api/v1/community/posts/{$question}/responses";
        $this->postJson($path, ['body' => 'Client answer'])->assertForbidden();
        Sanctum::actingAs($lawyer);
        $this->getJson('/api/v1/community/posts?section=advice&q=Lease')
            ->assertOk()->assertJsonPath('data.data.0.author', 'Anonymous');
        $this->postJson($path, ['body' => 'Keep the agreement.'])->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.data.0.author', $lawyer->name);
        $this->getJson('/api/v1/community/posts?section=advice&status=Answered&q=Lease')
            ->assertOk()->assertJsonPath('data.data.0.answer_author', $lawyer->name)
            ->assertJsonPath('data.data.0.response_count', 1);
    }

    public function test_my_questions_only_lists_the_signed_in_clients_posts(): void
    {
        $client = $this->userWithRoles();
        $otherClient = $this->userWithRoles();
        $question = ['section' => 'advice', 'body' => 'What records should I keep?'];
        DB::table('community_posts')->insert([
            [...$question, 'title' => 'Lease renewal', 'user_id' => $client->id, 'hidden_at' => null],
            [...$question, 'title' => 'Hidden question', 'user_id' => $client->id, 'hidden_at' => now()],
            [...$question, 'title' => 'Another client’s question', 'user_id' => $otherClient->id, 'hidden_at' => null],
        ]);

        Sanctum::actingAs($client);
        $this->getJson('/api/v1/community/posts?section=advice&mine=1&user_id='.$otherClient->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.title', 'Hidden question')
            ->assertJsonPath('data.data.1.title', 'Lease renewal');
    }

    public function test_only_the_author_can_read_answers_to_a_hidden_question(): void
    {
        $client = $this->userWithRoles();
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $post = DB::table('community_posts')->insertGetId([
            'section' => 'advice',
            'user_id' => $client->id,
            'title' => 'Hidden question',
            'body' => 'What records should I keep?',
            'hidden_at' => now(),
        ]);
        DB::table('community_responses')->insert([
            'post_id' => $post,
            'user_id' => $lawyer->id,
            'body' => 'Keep the agreement.',
        ]);

        $path = "/api/v1/community/posts/{$post}/responses";
        Sanctum::actingAs($client);
        $this->getJson($path)->assertOk()->assertJsonPath('data.data.0.body', 'Keep the agreement.');
        Sanctum::actingAs($lawyer);
        $this->getJson($path)->assertNotFound();
    }

    public function test_admin_publishes_news_and_readers_can_reply_only_within_its_discussion(): void
    {
        $this->actingAs($this->adminUser())->post(route('admin.publications.store'), [
            'section' => 'news',
            'title' => 'Court update',
            'body' => 'Announcement',
            'category' => 'court-rulings',
            'cover_url' => 'https://example.com/court.png',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::table('community_posts')->where('title', 'Court update')->value('id');
        $client = $this->userWithRoles();
        Sanctum::actingAs($client);
        $this->getJson('/api/v1/community/posts?section=news&category=court-rulings')
            ->assertOk()
            ->assertJsonPath('data.data.0.title', 'Court update')
            ->assertJsonPath('data.data.0.category', 'court-rulings')
            ->assertJsonPath('data.data.0.cover_url', 'https://example.com/court.png');
        $this->getJson('/api/v1/community/posts?section=news&category=policy')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');
        $path = "/api/v1/community/posts/{$id}/responses";
        $comment = $this->postJson($path, ['body' => 'Thank you'])->assertCreated()->json('data.id');
        Sanctum::actingAs($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $this->postJson($path, ['body' => 'Following up', 'parent_id' => $comment])->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.data.0.reply_to', $client->name);
        $this->postJson($path, ['body' => 'Invalid reply', 'parent_id' => 999999])->assertUnprocessable();
    }
}
