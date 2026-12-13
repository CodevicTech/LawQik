<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WrittenAdviceService;
use Illuminate\Console\Command;

class ExpireWrittenAdviceOrders extends Command
{
    protected $signature = 'written-advice:expire';

    protected $description = 'Expire written advice requests that were not accepted before the response deadline';

    public function handle(WrittenAdviceService $writtenAdviceService): int
    {
        $expired = $writtenAdviceService->expireDueOrders();

        $this->info("Expired {$expired} written advice request(s).");

        return self::SUCCESS;
    }
}
