<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\ServiceOrderFailed;
use App\Events\ServiceOrderPaid;
use App\Events\ServiceOrderRefunded;
use App\Listeners\ActivateDocumentAnalysisOnPayment;
use App\Listeners\ActivateDraftingOnPayment;
use App\Listeners\ActivateWrittenAdviceOrder;
use App\Listeners\CancelDocumentAnalysisOnPaymentFailure;
use App\Listeners\CancelDraftingOnPaymentFailure;
use App\Listeners\CancelWrittenAdviceOnPaymentFailure;
use App\Listeners\FinalizeDraftingOnRefund;
use App\Listeners\GrantAiCreditsOnServiceOrderPaid;
use App\Listeners\MarkDocumentAnalysisRefunded;
use App\Listeners\MarkWrittenAdviceRefunded;
use App\Listeners\ReverseAiCreditsOnServiceOrderRefunded;
use App\Services\AiProvider;
use App\Services\ConfiguredDocumentExtractionAdapter;
use App\Services\DocumentExtractionAdapter;
use App\Services\OpenAiCompatibleProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiProvider::class, fn ($app): AiProvider => $app->make(OpenAiCompatibleProvider::class));
        $this->app->bind(DocumentExtractionAdapter::class, fn ($app): DocumentExtractionAdapter => $app->make(ConfiguredDocumentExtractionAdapter::class));
    }

    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Event::listen(ServiceOrderPaid::class, ActivateWrittenAdviceOrder::class);
        Event::listen(ServiceOrderRefunded::class, MarkWrittenAdviceRefunded::class);
        Event::listen(ServiceOrderFailed::class, CancelWrittenAdviceOnPaymentFailure::class);
        Event::listen(ServiceOrderPaid::class, GrantAiCreditsOnServiceOrderPaid::class);
        Event::listen(ServiceOrderPaid::class, ActivateDocumentAnalysisOnPayment::class);
        Event::listen(ServiceOrderRefunded::class, MarkDocumentAnalysisRefunded::class);
        Event::listen(ServiceOrderFailed::class, CancelDocumentAnalysisOnPaymentFailure::class);
        Event::listen(ServiceOrderPaid::class, ActivateDraftingOnPayment::class);
        Event::listen(ServiceOrderRefunded::class, FinalizeDraftingOnRefund::class);
        Event::listen(ServiceOrderFailed::class, CancelDraftingOnPaymentFailure::class);
        Event::listen(ServiceOrderRefunded::class, ReverseAiCreditsOnServiceOrderRefunded::class);

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('auth', function (Request $request): Limit {
            $identity = Str::lower((string) ($request->input('identifier') ?: $request->input('identity') ?: $request->input('email') ?: $request->input('phone_e164') ?: $request->input('phone') ?: $request->ip()));

            return Limit::perMinute(5)->by($identity.'|'.$request->ip());
        });

        RateLimiter::for('otp', function (Request $request): Limit {
            $destination = Str::lower((string) ($request->input('destination') ?: $request->ip()));

            return Limit::perMinute(3)->by($destination.'|'.$request->ip());
        });

        RateLimiter::for('mutations', function (Request $request): Limit {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }
}
