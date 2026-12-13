<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            throw ApiException::unauthorized();
        }

        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || $key === '' || strlen($key) > 120) {
            throw ApiException::badRequest(
                'Idempotency-Key header is required and must be at most 120 characters.',
                'IDEMPOTENCY_KEY_REQUIRED',
            );
        }

        $requestHash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        $existing = IdempotencyKey::query()
            ->where('user_id', $request->user()->id)
            ->where('key', $key)
            ->first();

        if ($existing) {
            if ($existing->expires_at->isPast()) {
                $existing->delete();
            } elseif ($existing->request_hash !== $requestHash) {
                throw ApiException::conflict(
                    'Idempotency-Key was already used with a different request.',
                    'IDEMPOTENCY_CONFLICT',
                );
            } else {
                return response()->json($existing->response_body, $existing->response_status);
            }
        }

        $response = $next($request);

        if ($response->getStatusCode() < 400) {
            $body = json_decode($response->getContent() ?: '{}', true);

            IdempotencyKey::query()->create([
                'user_id' => $request->user()->id,
                'key' => $key,
                'endpoint' => $request->path(),
                'request_hash' => $requestHash,
                'response_status' => $response->getStatusCode(),
                'response_body' => is_array($body) ? $body : [],
                'expires_at' => now()->addDay(),
            ]);
        }

        return $response;
    }
}
