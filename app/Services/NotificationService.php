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
    private const MOBILE_EVENTS = [
        'verification.activated', 'payout.review', 'order.call', 'paid_order.assigned', 'consultation.accepted', 'consultation.cancelled', 'consultation.reassigned',
        'consultation.callback', 'consultation.callback_due', 'consultation.wait_requested',
        'consultation.documents_requested', 'consultation.review_delivered',
        'consultation.assignment_failed', 'consultation.reminder', 'consultation.message',
        'lawyer.service_reviewed', 'lawyer_price.approve', 'lawyer_price.reject', 'call.missed',
    ];

    public static function answerEmailEnabled(): bool
    {
        return ! in_array(config('mail.default'), [null, '', 'log', 'array'], true);
    }

    public function questionAnswered(User $owner, int $post, int $answer): void
    {
        $channels = ['in_app'];
        if (self::answerEmailEnabled() && $owner->email_verified_at && $owner->email) {
            $channels[] = 'email';
        }
        foreach ($channels as $channel) {
            $this->notify($owner, 'community.answer', 'A lawyer answered your question',
                'Open Free legal questions and select My Questions to read the reply.',
                ['post_id' => $post, 'answer_id' => $answer], $channel);
        }
    }

    public static function mobilePushEnabled(): bool
    {
        return config('services.fcm.delivery') === 'enabled'
            && config('services.fcm.project') && config('services.fcm.account');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(User $user, string $eventType, string $title, string $body, array $data = [], string $channel = 'in_app'): ?Notification
    {
        if ($channel === 'push' && ! self::mobilePushEnabled()) {
            return null;
        }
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

        if ($channel === 'push' || $channel === 'sms') {
            DB::afterCommit(static function () use ($notification): void {
                try {
                    $job = dispatch(new DispatchNotification($notification->id));
                    if ($notification->event_type === 'consultation.message'
                        && config('queue.default') !== 'sync') {
                        $job->delay(now()->addSeconds(8));
                    }
                    unset($job);
                } catch (\Throwable $error) {
                    report($error);
                }
            });
        } else {
            dispatch(new DispatchNotification($notification->id));
        }

        if ($channel === 'in_app' && $eventType !== 'community.answer') {
            $channels = NotificationPreference::query()->where('user_id', $user->id)
                ->where('event_type', '*')->where('is_enabled', true)->whereIn('channel', ['push', 'email', 'sms'])
                ->pluck('channel');
            if (in_array($eventType, self::MOBILE_EVENTS, true) && ! $channels->contains('push')) {
                $channels->push('push');
            }
            if ($eventType === 'verification.activated') {
                app(ApiServiceSettingsService::class)->applyRuntimeOverrides();
                if (! $channels->contains('sms')) {
                    $channels->push('sms');
                }
            }
            foreach ($channels as $deliveryChannel) {
                if (($deliveryChannel === 'push' && self::mobilePushEnabled() && ! in_array($eventType, ['offer.received', 'call.incoming'], true))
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
