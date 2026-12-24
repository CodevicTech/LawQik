<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Http\Client\Response;

final class OpenAiFailure
{
    public static function fromResponse(Response $response): ApiException
    {
        $error = $response->json('error.code');
        $code = match (true) {
            $response->json('incomplete_details.reason') === 'max_output_tokens' => 'AI_OUTPUT_LIMIT',
            $response->status() === 401, $error === 'invalid_api_key' => 'AI_KEY_REJECTED',
            in_array($error, ['insufficient_quota', 'billing_hard_limit_reached'], true) => 'AI_QUOTA',
            $error === 'model_not_found' => 'AI_MODEL',
            $response->status() === 403 => 'AI_ACCESS',
            $response->status() === 429 => 'AI_RATE_LIMIT',
            $response->clientError() => 'AI_REQUEST_REJECTED',
            default => 'AI_PROVIDER_FAILED',
        };

        return ApiException::unavailable(match ($code) {
            'AI_OUTPUT_LIMIT' => 'The answer exceeded the length limit. Try asking one specific question.',
            'AI_RATE_LIMIT' => 'AI Lawyer is busy. Please try again in a minute.',
            'AI_PROVIDER_FAILED' => 'AI Lawyer is temporarily unavailable. Please try again later.',
            default => 'AI Lawyer is unavailable. Please contact support.',
        }, $code);
    }

    public static function guidance(ApiException $exception): string
    {
        return match ($exception->errorCode) {
            'AI_OUTPUT_LIMIT' => 'OpenAI reached the output limit. Increase max tokens or choose a less verbose model.',
            'AI_KEY_REJECTED' => 'OpenAI rejected the saved API key. Replace it with a valid project key.',
            'AI_QUOTA' => 'OpenAI reported insufficient quota. Check API billing and project limits.',
            'AI_MODEL' => 'OpenAI could not access the selected model. Check the model ID and project access.',
            'AI_ACCESS' => 'OpenAI denied access. Check project permissions and model access.',
            'AI_REQUEST_REJECTED' => 'OpenAI rejected the request. Check Responses API and structured output support, and verify any knowledge library belongs to this project.',
            default => $exception->getMessage(),
        };
    }
}
