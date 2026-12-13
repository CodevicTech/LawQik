<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw ApiException::unauthorized();
        }

        $allowed = collect($roles)
            ->flatMap(fn (string $role): array => explode('|', $role))
            ->filter()
            ->all();

        if ($allowed === [] || ! $user->hasAnyRole($allowed)) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                abort(403);
            }

            throw ApiException::forbidden();
        }

        return $next($request);
    }
}
