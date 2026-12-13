<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ServiceOrderPaid;
use App\Models\DocumentAnalysisOrder;
use App\Services\DocumentAnalysisService;

class ActivateDocumentAnalysisOnPayment
{
    public function __construct(private readonly DocumentAnalysisService $documentAnalysisService) {}

    public function handle(ServiceOrderPaid $event): void
    {
        $order = DocumentAnalysisOrder::query()
            ->where('service_order_id', $event->serviceOrder->id)
            ->first();

        if ($order === null) {
            return;
        }

        $this->documentAnalysisService->activate($order);
    }
}
