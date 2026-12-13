<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DraftingOrder;
use App\Services\DraftingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $orderId) {}

    public function handle(DraftingService $draftingService): void
    {
        $order = DraftingOrder::query()->find($this->orderId);

        if ($order === null || $order->status !== DraftingOrder::STATUS_AI_DRAFTING) {
            return;
        }

        $draftingService->generateDraft($order);
    }
}
