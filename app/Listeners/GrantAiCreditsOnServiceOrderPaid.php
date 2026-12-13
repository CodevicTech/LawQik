<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderPaid;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\CreditService;
use App\Services\NotificationService;

class GrantAiCreditsOnServiceOrderPaid
{
    public function __construct(
        private readonly CreditService $creditService,
        private readonly NotificationService $notificationService,
    ) {}

    public function handle(ServiceOrderPaid $event): void
    {
        $order = $event->serviceOrder;

        if ($order->service_type !== 'ai_credits') {
            return;
        }

        $credits = (int) data_get($order->price_snapshot ?? [], 'ai_credit_package.credits', 0);

        if ($credits <= 0) {
            return;
        }

        $customer = User::query()->findOrFail($order->customer_id);

        $transaction = $this->creditService->grant(
            $customer,
            $credits,
            'AI credit package purchase',
            'service_order:'.$order->id,
            [
                'package_code' => data_get($order->price_snapshot ?? [], 'ai_credit_package.code'),
                'service_order_public_id' => $order->public_id,
            ],
            null,
            $order,
            CreditTransaction::TYPE_PURCHASE,
        );

        if (! $transaction->wasRecentlyCreated) {
            return;
        }

        $this->notificationService->notify(
            $customer,
            'ai_credits.purchased',
            'AI credits added',
            $credits.' AI credits have been added to your account.',
            ['service_order_public_id' => $order->public_id, 'credits' => $credits],
        );
    }
}
