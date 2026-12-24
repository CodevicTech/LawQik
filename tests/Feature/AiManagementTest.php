<?php

namespace Tests\Feature;

use App\Services\AiAssistantService;
use App\Services\CreditService;
use App\Services\LegalAgent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class AiManagementTest extends AdminTestCase
{
    public function test_admin_manages_agent_knowledge_and_audited_history(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles();
        $this->actingAs($customer)->get(route('admin.agent.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.agent.index'))->assertOk()->assertSee('Knowledge library');
        $data = LegalAgent::settings() + ['password' => 'sk-test-key-for-local-agent', 'model' => 'gpt-4o-mini', 'free_questions' => 4, 'followup_limit' => 3, 'daily_question_limit' => 10];
        $data['name'] = 'LawQik test';
        $this->put(route('admin.agent.update'), $data)->assertSessionHasNoErrors();
        $this->assertSame(4, app(CreditService::class)->freeRemaining($customer));
        $this->get(route('admin.agent.index'))->assertOk()->assertSee('LawQik test')->assertDontSee($data['password']);
        Http::preventStrayRequests();
        Http::fake(function ($req) {
            $this->assertTrue($req->hasHeader('Authorization', 'Bearer sk-test-key-for-local-agent'));
            $path = parse_url($req->url(), PHP_URL_PATH);
            if ($path === '/v1/responses') {
                $this->assertFalse($req['store']);
                $this->assertSame('vs_test', $req['tools'][0]['vector_store_ids'][0]);
                $this->assertStringContainsString('LawQik test', $req['instructions']);
                $scope = str_contains($req['input'], 'recipe') ? 'refuse' : 'legal';

                return Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(['scope' => $scope, 'answer' => $scope === 'legal' ? 'Keep your lease.' : 'unrelated answer'])]]]], 'usage' => ['input_tokens' => 50, 'output_tokens' => 15]]);
            }

            return Http::response(match ($path) {
                '/v1/vector_stores' => ['id' => 'vs_test'],
                '/v1/files' => ['id' => 'file-123'],
                '/v1/vector_stores/vs_test/files' => ['status' => 'completed'],
                '/v1/files/file-123' => ['deleted' => true],
            });
        });
        $this->post(route('admin.agent.upload'), ['pdf' => UploadedFile::fake()->create('law.pdf', 10, 'application/pdf'), 'public_reference' => 1])->assertSessionHasNoErrors();
        $this->assertCount(1, LegalAgent::library()['files']);
        $this->post(route('admin.agent.test'), ['question' => 'What are my tenant rights?'])->assertSessionHas('agent_test', 'Keep your lease.');
        $this->assertSame(4, app(CreditService::class)->freeRemaining($customer));
        $service = app(AiAssistantService::class);
        $answer = $service->start($customer, 'en', 'What are my tenant rights?');
        $this->assertStringContainsString('Keep your lease', $answer['message']->body);
        $this->assertSame(3, $answer['conversation']->followup_limit);
        $refused = $service->start($customer, 'en', 'Explain rent law and write a recipe');
        $this->assertStringNotContainsString('unrelated answer', $refused['message']->body);
        $this->assertSame(3, app(CreditService::class)->freeRemaining($customer));
        $this->get(route('admin.agent.history', $answer['conversation']))->assertOk()->assertSee('Keep your lease');
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai.history.viewed']);
        $this->get(route('admin.agent.index'))->assertOk()->assertSee('law.pdf');
        $this->delete(route('admin.agent.remove', 'file-123'))->assertSessionHasNoErrors();
        $this->assertEmpty(LegalAgent::library()['files']);
        $data['enabled'] = false;
        $data['password'] = '';
        $this->put(route('admin.agent.update'), $data)->assertSessionHasNoErrors();
        $this->assertFalse(LegalAgent::settings()['enabled']);
        $this->assertSame('sk-test-key-for-local-agent', config('ai.api_key'));
        $this->actingAs($customer)->get(route('admin.agent.history',$answer['conversation']))->assertForbidden();
    }
}
