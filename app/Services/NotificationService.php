<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\DispatchNotification;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(User $user, string $eventType, string $title, string $body, array $data = [], string $channel = 'in_app'): ?Notification
    {
        $channelPreference = NotificationPreference::query()->where('user_id', $user->id)
            ->where('event_type', '*')->where('channel', $channel)->value('is_enabled');
        if ($channelPreference === false) {
            return null;
        }
        $enabled = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('event_type', $eventType)
            ->where('channel', $channel)
            ->value('is_enabled');

        if ($enabled === false) {
            return null;
        }

        $notification = Notification::query()->create([
            'user_id' => $user->id,
            'channel' => $channel,
            'event_type' => $eventType,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'status' => 'queued',
        ]);

        dispatch(new DispatchNotification($notification->id));

        if ($channel === 'in_app') {
            $channels = NotificationPreference::query()->where('user_id', $user->id)
                ->where('event_type', '*')->where('is_enabled', true)->whereIn('channel', ['push', 'email', 'sms'])
                ->pluck('channel');
            foreach ($channels as $deliveryChannel) {
                if (($deliveryChannel === 'push' && config('services.fcm.project') && config('services.fcm.account'))
                    || ($deliveryChannel === 'email' && $user->email_verified_at && ! in_array(config('mail.default'), ['log', 'array'], true))
                    || ($deliveryChannel === 'sms' && $user->phone_verified_at && $user->phone_e164 && config('services.otp.sms_endpoint'))) {
                    $this->notify($user, $eventType, $title, $body, [...$data, 'mirrored_delivery' => true], $deliveryChannel);
                }
            }
        }

        return $notification;
    }

    /**
     * @param  array<int, array<string, mixed>>  $preferences
     */
    public function replacePreferences(User $user, array $preferences): void
    {
        foreach ($preferences as $preference) {
            DB::table('notification_preferences')->updateOrInsert(
                [
                    'user_id' => $user->id,
                    'event_type' => $preference['event_type'],
                    'channel' => $preference['channel'],
                ],
                [
                    'is_enabled' => $preference['is_enabled'],
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function markRead(User $user, Notification $notification): Notification
    {
        if ($notification->user_id !== $user->id) {
            throw ApiException::forbidden();
        }

        $notification->update(['status' => 'read', 'read_at' => now()]);

        return $notification->fresh();
    }

    public function markAllRead(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', 'read')
            ->update(['status' => 'read', 'read_at' => now()]);
    }
}
