<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureAiCredits;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForceJsonApi;
use App\Http\Middleware\RequestId;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        if (filled(env('RAILWAY_PUBLIC_DOMAIN'))) {
            $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
        }

        $middleware->redirectGuestsTo('/admin/login');
        $middleware->append(RequestId::class);

        $middleware->alias([
            'role' => EnsureRole::class,
            'idempotent' => EnsureIdempotency::class,
            'api.json' => ForceJsonApi::class,
            'ai.credits' => EnsureAiCredits::class,
        ]);

        $middleware->throttleApi('api');
        $middleware->api(append: [EnsureAccountActive::class]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->call(fn () => app(\App\Services\ConsultationService::class)->expireRingingCalls())->everyMinute();
        $schedule->command('consultations:expire-offers')
            ->name('expire-consultation-offers')
            ->everyThirtySeconds()
            ->withoutOverlapping(5)
            ->onOneServer();

        $schedule->command('written-advice:expire')
            ->name('expire-written-advice-orders')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->onOneServer();

        $schedule->command('document-analysis:prune-reports')
            ->name('prune-document-analysis-reports')
            ->daily()
            ->withoutOverlapping(5)
            ->onOneServer();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['settings']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ApiException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details,
                $exception->status,
            );
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error(
                'VALIDATION_FAILED',
                'The given data was invalid.',
                $exception->errors(),
                422,
            );
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('UNAUTHENTICATED', 'Authentication required.', [], 401);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('FORBIDDEN', 'You are not allowed to perform this action.', [], 403);
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('NOT_FOUND', 'Resource not found.', [], 404);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('NOT_FOUND', 'Endpoint not found.', [], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('RATE_LIMITED', 'Too many requests. Please try again later.', [], 429);
        });
    })->create();
