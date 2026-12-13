<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderRefunded;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\CreditService;
use App\Services\NotificationService;

class ReverseAiCreditsOnServiceOrderRefunded
{
    public function __construct(
        private readonly CreditService $creditService,
        private readonly NotificationService $notificationService,
    ) {}

    public function handle(ServiceOrderRefunded $event): void
    {
        $order = $event->serviceOrder;

        if ($order->service_type !== 'ai_credits') {
            return;
        }

        $credits = (int) data_get($order->price_snapshot ?? [], 'ai_credit_package.credits', 0);
        $customer = User::query()->findOrFail($order->customer_id);
        $reversible = min($credits, $this->creditService->balance($customer));

        if ($reversible <= 0) {
            return;
        }

        $transaction = $this->creditService->grant(
            $customer,
            $reversible,
            'AI credit purchase refunded',
            'refund:service_order:'.$order->id,
            ['service_order_public_id' => $order->public_id],
            null,
            $order,
            CreditTransaction::TYPE_DEBIT,
        );

        if (! $transaction->wasRecentlyCreated) {
            return;
        }

        $this->notificationService->notify(
            $customer,
            'ai_credits.refunded',
            'AI credits adjusted',
            $reversible.' AI credits were removed because your purchase was refunded.',
            ['service_order_public_id' => $order->public_id, 'credits' => $reversible],
        );
    }
}
