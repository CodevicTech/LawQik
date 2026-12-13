<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\CreditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAiCredits
{
    public function __construct(private readonly CreditService $creditService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user();

        if ($customer === null) {
            throw ApiException::unauthorized();
        }

        if ($this->creditService->freeRemaining($customer) <= 0 && $this->creditService->balance($customer) <= 0) {
            throw ApiException::conflict(
                'Your free AI questions are used up. Purchase credits to continue.',
                'INSUFFICIENT_CREDITS',
            );
        }

        return $next($request);
    }
}
