<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ConsultationAccepted implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    public string $connection = 'dispatch_redis';

    public string $queue = 'lawqik-realtime';

    public function __construct(
        private readonly int $customerId,
        private readonly int $lawyerProfileId,
        private readonly array $payload,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('customer.'.$this->customerId),
            new PrivateChannel('lawyer.'.$this->lawyerProfileId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ConsultationAccepted';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
