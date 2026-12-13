<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DocumentAnalysisService;
use Illuminate\Console\Command;

class PruneDocumentAnalysisReports extends Command
{
    protected $signature = 'document-analysis:prune-reports';

    protected $description = 'Delete private extracted-text reports that have passed their retention period';

    public function handle(DocumentAnalysisService $documentAnalysisService): int
    {
        $pruned = $documentAnalysisService->pruneExpiredReports();

        $this->info("Pruned {$pruned} expired document analysis report(s).");

        return self::SUCCESS;
    }
}
