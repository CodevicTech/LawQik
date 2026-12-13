<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderRefunded;
use App\Models\DocumentAnalysisOrder;
use App\Models\User;
use App\Services\NotificationService;

class MarkDocumentAnalysisRefunded
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function handle(ServiceOrderRefunded $event): void
    {
        $orders = DocumentAnalysisOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->where('status', '!=', DocumentAnalysisOrder::STATUS_REFUNDED)
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        DocumentAnalysisOrder::query()
            ->whereIn('id', $orders->pluck('id'))
            ->update(['status' => DocumentAnalysisOrder::STATUS_REFUNDED]);

        $customer = User::query()->find($event->serviceOrder->customer_id);

        if ($customer === null) {
            return;
        }

        foreach ($orders as $order) {
            $this->notificationService->notify(
                $customer,
                'document_analysis.refunded',
                'Analysis refunded',
                'Your document analysis payment was refunded.',
                ['document_analysis_order_public_id' => $order->public_id],
            );
        }
    }
}
