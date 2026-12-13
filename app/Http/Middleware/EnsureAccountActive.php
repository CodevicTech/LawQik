<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('sanctum')->user();

        if ($user !== null && in_array($user->status, ['suspended', 'banned'], true)) {
            $user->currentAccessToken()?->delete();

            throw new ApiException('This account has been blocked.', 'ACCOUNT_BLOCKED', 403);
        }

        return $next($request);
    }
}
