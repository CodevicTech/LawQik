<?php

declare(strict_types=1);

use App\Console\Commands\ExpireConsultationOffers;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::addCommands([ExpireConsultationOffers::class]);

Artisan::command('operations:tick', function () {
    cache()->lock('operations.tick', 120)->get(function () {
        $service = app(\App\Services\ConsultationService::class);
        $service->expireRingingCalls();
        if (\Illuminate\Support\Facades\Artisan::call('consultations:expire-offers') === 0) {
            cache()->put('operations.heartbeat', now()->toIso8601String(), 120);
        }
    });
})->purpose('Check assignment timeouts and missed callbacks');
