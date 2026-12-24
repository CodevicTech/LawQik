<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Http;

class OpenAiCompatibleProvider implements AiProvider
{
    public function answer(string $systemPrompt, string $question, string $language): array
    {
        $baseUrl = (string) config('ai.base_url', '');
        $apiKey = (string) config('ai.api_key', '');

        if ($baseUrl === '' || $apiKey === '') {
            throw ApiException::unavailable('The AI service is not configured.', 'AI_NOT_CONFIGURED');
        }

        $response = Http::withToken($apiKey)->withoutRedirecting()
            ->timeout((int) config('ai.timeout_seconds', 30))
            ->post(rtrim($baseUrl, '/').'/chat/completions', [
                'model' => (string) config('ai.model', 'gpt-4o-mini'),
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $question],
                ],
                'temperature' => 0.2,
            ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('The AI service is temporarily unavailable.', 'AI_PROVIDER_FAILED');
        }

        $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

        if ($text === '') {
            throw ApiException::unavailable('The AI service returned an empty answer.', 'AI_PROVIDER_FAILED');
        }

        $promptTokens = max(0, (int) data_get($response->json(), 'usage.prompt_tokens', 0));
        $completionTokens = max(0, (int) data_get($response->json(), 'usage.completion_tokens', 0));
        $costMinor = $this->costMinor($promptTokens, $completionTokens);

        return [
            'text' => $text,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'cost_minor' => $costMinor,
        ];
    }

    private function costMinor(int $promptTokens, int $completionTokens): int
    {
        $promptRate = (int) config('ai.cost_per_million_prompt_tokens_minor', 0);
        $completionRate = (int) config('ai.cost_per_million_completion_tokens_minor', 0);

        return (int) round(($promptTokens * $promptRate + $completionTokens * $completionRate) / 1000000);
    }
}
