<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderPaid;
use App\Services\WrittenAdviceService;

class ActivateWrittenAdviceOrder
{
    public function __construct(private readonly WrittenAdviceService $writtenAdviceService) {}

    public function handle(ServiceOrderPaid $event): void
    {
        if ($event->serviceOrder->service_type !== 'written_advice') {
            return;
        }

        $this->writtenAdviceService->activateAfterPayment($event->serviceOrder);
    }
}
