<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\Consultation;
use App\Models\LegalSource;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AiAssistantService;
use App\Services\AiProvider;
use App\Services\CreditService;

class AiAssistantTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeProvider('You may have options. Please verify the exact position with a qualified advocate.');
        SystemSetting::query()->updateOrCreate(
            ['key' => 'ai.free_questions'],
            ['value' => 3, 'description' => 'Test override'],
        );
        SystemSetting::query()->updateOrCreate(
            ['key' => 'ai.daily_question_limit'],
            ['value' => 50, 'description' => 'Test override'],
        );
    }

    public function test_english_and_hindi_answers_include_disclaimer_and_curated_sources(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $english = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/conversations', [
                'language' => 'en',
                'question' => 'What are my rights if my landlord does not return the deposit?',
            ])
            ->assertCreated()
            ->assertJsonPath('data.free_question', true)
            ->assertJsonPath('data.credits_debited', false);

        $this->assertStringContainsString(AiAssistantService::DISCLAIMER_EN, $english->json('data.message.body'));
        $this->assertSame(false, $english->json('data.message.metadata.advocate_reviewed'));
        $this->assertTrue($english->json('data.message.metadata.ai_generated'));

        $sourceUrls = LegalSource::query()->active()->pluck('url')->all();
        foreach ($english->json('data.sources') as $source) {
            $this->assertContains($source['url'], $sourceUrls);
        }

        $hindi = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/conversations', [
                'language' => 'hi',
                'question' => 'किरायेदार को जमानत वापस नहीं मिल रही है, क्या करूँ?',
            ])
            ->assertCreated();

        $this->assertStringContainsString(AiAssistantService::DISCLAIMER_HI, $hindi->json('data.message.body'));
        $this->assertSame('hi', $hindi->json('data.conversation.language'));
    }

    public function test_follow_up_limit_is_enforced_on_the_backend(): void
    {
        $customer = $this->userWithRoles(['customer']);
        app(CreditService::class)->grant($customer, 5, 'Test grant', 'ai-followup-grant');
        $created = $this->ask($customer, 'My tenant left without paying rent. What can I do?');
        $conversation = $created->json('data.conversation.public_id');

        $this->reply($customer, $conversation, 'Can I send a notice first?')->assertOk();
        $this->reply($customer, $conversation, 'What should the notice include?')->assertOk();

        $this->reply($customer, $conversation, 'And after that?')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'AI_FOLLOWUP_LIMIT');
    }

    public function test_credits_are_debited_after_success_once_free_questions_are_exhausted(): void
    {
        $customer = $this->userWithRoles(['customer']);
        SystemSetting::query()->updateOrCreate(['key' => 'ai.free_questions'], ['value' => 0]);
        app(CreditService::class)->grant($customer, 5, 'Test grant', 'ai-assistant-grant');

        $response = $this->ask($customer, 'Can a landlord keep the security deposit?');

        $response->assertCreated()
            ->assertJsonPath('data.free_question', false)
            ->assertJsonPath('data.credits_debited', true);

        $this->assertSame(4, app(CreditService::class)->balance($customer));
        $this->assertSame(1, AiUsageLog::query()->where('status', AiUsageLog::STATUS_SUCCESS)->count());
    }

    public function test_provider_failure_never_debits_credits(): void
    {
        $customer = $this->userWithRoles(['customer']);
        SystemSetting::query()->updateOrCreate(['key' => 'ai.free_questions'], ['value' => 0]);
        app(CreditService::class)->grant($customer, 5, 'Test grant', 'ai-failure-grant');

        $this->app->bind(AiProvider::class, fn (): AiProvider => new class implements AiProvider
        {
            public function answer(string $systemPrompt, string $question, string $language): array
            {
                throw ApiException::unavailable('Provider offline.', 'AI_PROVIDER_FAILED');
            }
        });

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/conversations', ['question' => 'Is a verbal rental agreement valid?'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'AI_PROVIDER_FAILED');

        $this->assertSame(5, app(CreditService::class)->balance($customer));
        $this->assertSame(1, AiUsageLog::query()->where('status', AiUsageLog::STATUS_FAILED)->count());
        $this->assertSame(0, AiConversation::query()->count());
    }

    public function test_invented_citations_are_removed_and_only_curated_sources_are_returned(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $this->fakeProvider('Section 499 of the Indian Penal Code applies. See 2019 XYZ v. ABC for details.');

        $response = $this->ask($customer, 'What is the law on defamation?')->assertCreated();
        $body = (string) $response->json('data.message.body');

        $this->assertStringNotContainsString('Section 499', $body);
        $this->assertStringNotContainsString('XYZ v. ABC', $body);
        $this->assertStringContainsString(AiAssistantService::DISCLAIMER_EN, $body);

        $allowedUrls = LegalSource::query()->active()->pluck('url')->all();
        foreach ($response->json('data.sources') as $source) {
            $this->assertContains($source['url'], $allowedUrls);
        }
    }

    public function test_out_of_scope_question_is_refused_without_calling_the_provider(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $counter = (object) ['calls' => 0];
        $this->app->bind(AiProvider::class, fn (): AiProvider => new class($counter) implements AiProvider
        {
            public function __construct(private readonly object $counter) {}

            public function answer(string $systemPrompt, string $question, string $language): array
            {
                $this->counter->calls++;

                return ['text' => 'Should not be used.', 'prompt_tokens' => 0, 'completion_tokens' => 0, 'cost_minor' => 0];
            }
        });

        $response = $this->ask($customer, 'Tell me a joke about the weather.')->assertCreated();

        $this->assertSame(0, $counter->calls);
        $this->assertSame(1, AiUsageLog::query()->where('status', AiUsageLog::STATUS_REFUSED)->count());
        $this->assertStringContainsString(AiAssistantService::DISCLAIMER_EN, (string) $response->json('data.message.body'));
        $this->assertSame(3, app(CreditService::class)->freeRemaining($customer));
    }

    public function test_ai_rate_limit_is_enforced(): void
    {
        $customer = $this->userWithRoles(['customer']);
        app(CreditService::class)->grant($customer, 100, 'Test grant', 'ai-rate-limit-grant');

        for ($index = 1; $index <= 10; $index++) {
            $this->ask($customer, 'Legal question number '.$index)->assertCreated();
        }

        $this->ask($customer, 'One question too many?')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_ai_product_never_exposes_consultation_or_assignment_routes(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/ai/consultations')
            ->assertNotFound();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/ai/consultations/1/offers/1/accept', [])
            ->assertNotFound();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/ai/channels/private-consultation.1/join', [])
            ->assertNotFound();

        $this->ask($customer, 'My neighbour built a wall on my land. What are my options?')->assertCreated();

        $this->assertSame(0, Consultation::query()->count());
    }

    public function test_customer_cannot_read_another_customers_ai_conversation(): void
    {
        $owner = $this->userWithRoles(['customer'], ['email' => 'ai-owner@example.test']);
        $other = $this->userWithRoles(['customer'], ['email' => 'ai-other@example.test']);
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->id,
            'language' => 'en',
            'status' => AiConversation::STATUS_ACTIVE,
            'followup_limit' => 2,
            'message_count' => 0,
        ]);

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/v1/ai/conversations/'.$conversation->public_id)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    private function ask(User $customer, string $question)
    {
        return $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/conversations', [
                'language' => 'en',
                'question' => $question,
            ]);
    }

    private function reply(User $customer, string $conversationPublicId, string $question)
    {
        return $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/ai/conversations/'.$conversationPublicId.'/messages', [
                'question' => $question,
            ]);
    }

    private function fakeProvider(string $answer): void
    {
        $this->app->bind(AiProvider::class, fn (): AiProvider => new class($answer) implements AiProvider
        {
            public function __construct(private readonly string $answer) {}

            public function answer(string $systemPrompt, string $question, string $language): array
            {
                return [
                    'text' => $this->answer,
                    'prompt_tokens' => 10,
                    'completion_tokens' => 5,
                    'cost_minor' => 1,
                ];
            }
        });
    }
}
