<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Consultation;
use App\Services\ConsultationService;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AssignConsultation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $consultationId)
    {
        if (getenv('RAILWAY_ENVIRONMENT_ID')) {
            $this->onQueue('lawqik-assignments');
        }
    }

    public function uniqueId(): string
    {
        return self::class.':'.$this->consultationId;
    }

    public function handle(ConsultationService $consultationService): void
    {
        $consultation = Consultation::query()->find($this->consultationId);

        if ($consultation === null || $consultation->status !== 'awaiting_assignment') {
            return;
        }

        $consultationService->assignNext($consultation);
    }

    public function failed(Throwable $exception): void
    {
        $consultation = Consultation::query()->find($this->consultationId);

        if ($consultation === null) {
            return;
        }

        /** @var ConsultationService $consultationService */
        $consultationService = app(ConsultationService::class);
        $consultationService->markAssignmentFailed($consultation, 'assignment_job_failed');

        /** @var NotificationService $notificationService */
        $notificationService = app(NotificationService::class);
        $notificationService->notify(
            $consultation->customer,
            'consultation.assignment_job_failed',
            'Assignment needs attention',
            'We could not complete the automatic lawyer assignment.',
            [
                'consultation_id' => $consultation->public_id,
                'error' => $exception->getMessage(),
            ],
        );
    }
}
