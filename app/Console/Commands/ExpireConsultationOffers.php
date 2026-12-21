<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ConsultationService;
use Illuminate\Console\Command;

class ExpireConsultationOffers extends Command
{
    protected $signature = 'consultations:expire-offers';

    protected $description = 'Expire due consultation offers, wait requests and stale assignments';

    public function __construct(private readonly ConsultationService $consultationService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $expiredOffers = $this->consultationService->expireDueOffers();
        $expiredWaitRequests = $this->consultationService->expireDueWaitRequests();
        $expiredStaleAssignments = $this->consultationService->expireStaleAssignments();

        $this->info(sprintf(
            'Expired %d offer(s), %d wait request(s) and %d stale assignment(s).',
            $expiredOffers,
            $expiredWaitRequests,
            $expiredStaleAssignments,
        ));

        $this->consultationService->retryWaitingAssignments();
        $this->consultationService->completeExpiredConsultations();
        $this->consultationService->reassignMissedCallbacks();
        $this->consultationService->sendAppointmentReminders();

        return self::SUCCESS;
    }
}
