<?php

declare(strict_types=1);

namespace App\Events;

use App\Services\FastDispatch;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConsultationStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * @param  array<int, Channel>  $channels
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $channels,
        public readonly array $payload,
    ) {
        $this->connection = FastDispatch::enabled() ? 'dispatch_redis' : null;
    }

    public ?string $connection;

    public function broadcastQueue(): ?string
    {
        return $this->connection === 'dispatch_redis' ? 'lawqik-realtime' : null;
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return $this->channels;
    }

    public function broadcastAs(): string
    {
        return 'ConsultationStatusChanged';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
