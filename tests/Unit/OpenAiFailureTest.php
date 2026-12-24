<?php

namespace Tests\Unit;

use App\Services\OpenAiFailure;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Response as ClientResponse;
use PHPUnit\Framework\TestCase;

class OpenAiFailureTest extends TestCase
{
    public function test_provider_errors_are_classified_without_exposing_provider_text(): void
    {
        foreach ([[401, '', 'AI_KEY_REJECTED'], [429, 'insufficient_quota', 'AI_QUOTA'], [429, '', 'AI_RATE_LIMIT'], [404, 'model_not_found', 'AI_MODEL'], [200, '', 'AI_OUTPUT_LIMIT'], [500, '', 'AI_PROVIDER_FAILED']] as [$status,$error,$expected]) {
            $body = ['error' => ['code' => $error, 'message' => 'private']];
            if ($status === 200) {
                $body = ['incomplete_details' => ['reason' => 'max_output_tokens']];
            }
            $failure = OpenAiFailure::fromResponse(new ClientResponse(new Response($status, [], json_encode($body))));
            $this->assertSame($expected, $failure->errorCode);
            $this->assertStringNotContainsString('private', OpenAiFailure::guidance($failure));
            $this->assertStringNotContainsString('private', $failure->getMessage());
        }
    }
}
