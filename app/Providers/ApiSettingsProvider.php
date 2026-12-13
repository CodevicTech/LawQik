<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\ApiServiceSettingsService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;

class ApiSettingsProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            if (! Schema::hasTable('api_service_settings')) {
                return;
            }

            $this->app->make(ApiServiceSettingsService::class)->applyRuntimeOverrides();
        } catch (Throwable) {
            // Settings remain available from environment configuration until the
            // database and its migration are available.
        }
    }
}
