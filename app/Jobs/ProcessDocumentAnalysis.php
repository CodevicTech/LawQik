<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DocumentAnalysisOrder;
use App\Services\DocumentAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessDocumentAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $orderId) {}

    public function handle(DocumentAnalysisService $documentAnalysisService): void
    {
        $order = DocumentAnalysisOrder::query()->find($this->orderId);

        if ($order === null || $order->status !== DocumentAnalysisOrder::STATUS_PROCESSING) {
            return;
        }

        $documentAnalysisService->process($order);
    }
}
