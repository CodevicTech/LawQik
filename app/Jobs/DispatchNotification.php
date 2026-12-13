<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Notification;
use App\Services\FirebasePushService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class DispatchNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $notificationId) {}

    public function uniqueId(): string
    {
        return self::class.':'.$this->notificationId;
    }

    public function failed(?\Throwable $error): void
    {
        Notification::query()->whereKey($this->notificationId)
            ->where('status', 'queued')->update(['status' => 'failed']);
    }

    public function handle(FirebasePushService $push): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null || $notification->status === 'read') {
            return;
        }

        if ($notification->channel === 'push') {
            $push->send($notification);
        }
        Log::channel('single')->info('Notification dispatched', [
            'user_id' => $notification->user_id,
            'channel' => $notification->channel,
            'event_type' => $notification->event_type,
            'title' => $notification->title,
        ]);

        $notification->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
