<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderFailed;
use App\Models\DraftingOrder;
use App\Models\User;
use App\Services\NotificationService;

class CancelDraftingOnPaymentFailure
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ServiceOrderFailed $event): void
    {
        $orders = DraftingOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', DraftingOrder::STATUS_PENDING_PAYMENT)
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        DraftingOrder::query()
            ->whereIn('id', $orders->pluck('id'))
            ->update(['status' => DraftingOrder::STATUS_CANCELLED]);

        $customer = User::query()->find($event->serviceOrder->customer_id);

        if ($customer === null) {
            return;
        }

        foreach ($orders as $order) {
            $this->notificationService->notify(
                $customer,
                'drafting.payment_failed',
                'Payment failed',
                'Your drafting request was cancelled because the payment failed.',
                ['drafting_order_public_id' => $order->public_id],
            );
        }
    }
}
