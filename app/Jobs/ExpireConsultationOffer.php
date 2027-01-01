<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ConsultationOffer;
use App\Services\ConsultationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireConsultationOffer implements ShouldQueue
{
    use Queueable;

    public int $timeout = 15;

    public function __construct(public readonly int $offerId) {}

    public function handle(ConsultationService $service): void
    {
        $offer = ConsultationOffer::query()->find($this->offerId);
        if (! $offer || ! in_array($offer->status, ['offered', 'wait_requested'], true)) {
            return;
        }
        if ($offer->expires_at->isFuture()) {
            $this->release(max(1, $offer->expires_at->getTimestamp() - now()->getTimestamp()));

            return;
        }
        $service->expireOffer($offer, 'timeout');
    }
}
