<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderRefunded;
use App\Models\WrittenAdviceOrder;

class MarkWrittenAdviceRefunded
{
    public function handle(ServiceOrderRefunded $event): void
    {
        WrittenAdviceOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', '!=', WrittenAdviceOrder::STATUS_REFUNDED)
            ->update([
                'status' => WrittenAdviceOrder::STATUS_REFUNDED,
                'refunded_at' => now(),
            ]);
    }
}
