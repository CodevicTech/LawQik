<?php

declare(strict_types=1);

return [
    'provider' => env('AI_PROVIDER', 'openai_compatible'),
    'base_url' => env('AI_BASE_URL'),
    'api_key' => env('AI_API_KEY'),
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'free_questions' => (int) env('AI_FREE_QUESTIONS', 3),
    'max_question_length' => (int) env('AI_MAX_QUESTION_LENGTH', 4000),
    'daily_question_limit' => (int) env('AI_DAILY_QUESTION_LIMIT', 20),
    'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 30),
    'cost_per_million_prompt_tokens_minor' => (int) env('AI_PROMPT_COST_PER_MILLION_MINOR', 0),
    'cost_per_million_completion_tokens_minor' => (int) env('AI_COMPLETION_COST_PER_MILLION_MINOR', 0),
];
