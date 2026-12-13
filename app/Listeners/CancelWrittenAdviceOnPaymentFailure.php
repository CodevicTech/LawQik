<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderFailed;
use App\Models\WrittenAdviceOrder;

class CancelWrittenAdviceOnPaymentFailure
{
    public function handle(ServiceOrderFailed $event): void
    {
        WrittenAdviceOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', WrittenAdviceOrder::STATUS_PENDING_PAYMENT)
            ->update([
                'status' => WrittenAdviceOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => 'payment_failed',
            ]);
    }
}
