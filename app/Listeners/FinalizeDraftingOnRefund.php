<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderRefunded;
use App\Models\DraftingOrder;
use App\Models\User;
use App\Services\NotificationService;

class FinalizeDraftingOnRefund
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ServiceOrderRefunded $event): void
    {
        $orders = DraftingOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', '!=', DraftingOrder::STATUS_REFUNDED)
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        DraftingOrder::query()
            ->whereIn('id', $orders->pluck('id'))
            ->update(['status' => DraftingOrder::STATUS_REFUNDED]);

        $customer = User::query()->find($event->serviceOrder->customer_id);

        if ($customer === null) {
            return;
        }

        foreach ($orders as $order) {
            $this->notificationService->notify(
                $customer,
                'drafting.refunded',
                'Draft refunded',
                'Your drafting payment was refunded.',
                ['drafting_order_public_id' => $order->public_id],
            );
        }
    }
}
