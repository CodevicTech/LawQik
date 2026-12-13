<?php

declare(strict_types=1);

namespace App\Services;

interface AiProvider
{
    /**
     * @return array{text: string, prompt_tokens: int, completion_tokens: int, cost_minor: int}
     */
    public function answer(string $systemPrompt, string $question, string $language): array;
}
