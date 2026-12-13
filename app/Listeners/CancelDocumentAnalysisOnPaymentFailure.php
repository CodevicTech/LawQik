<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderFailed;
use App\Models\DocumentAnalysisOrder;
use App\Models\User;
use App\Services\NotificationService;

class CancelDocumentAnalysisOnPaymentFailure
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ServiceOrderFailed $event): void
    {
        $orders = DocumentAnalysisOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', DocumentAnalysisOrder::STATUS_PENDING_PAYMENT)
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        DocumentAnalysisOrder::query()
            ->whereIn('id', $orders->pluck('id'))
            ->update(['status' => DocumentAnalysisOrder::STATUS_CANCELLED]);

        $customer = User::query()->find($event->serviceOrder->customer_id);

        if ($customer === null) {
            return;
        }

        foreach ($orders as $order) {
            $this->notificationService->notify(
                $customer,
                'document_analysis.payment_failed',
                'Payment failed',
                'Your document analysis request was cancelled because the payment failed.',
                ['document_analysis_order_public_id' => $order->public_id],
            );
        }
    }
}
