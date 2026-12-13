<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderPaid;
use App\Models\DraftingOrder;
use App\Services\DraftingService;

class ActivateDraftingOnPayment
{
    public function __construct(private readonly DraftingService $draftingService) {}

    public function handle(ServiceOrderPaid $event): void
    {
        $order = DraftingOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->first();

        if ($order === null) {
            return;
        }

        $this->draftingService->activate($order);
    }
}
