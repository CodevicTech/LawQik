<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\ApiServiceSettingsService;
use App\Services\FirebasePushService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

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

    public function __construct(public readonly int $notificationId)
    {
        if (getenv('RAILWAY_ENVIRONMENT_ID')) {
            $this->onQueue('lawqik-delivery');
        }
    }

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

        if ($notification === null || $notification->status !== 'queued') {
            return;
        }

        if (NotificationPreference::query()->where('user_id', $notification->user_id)
            ->where('event_type', '*')->where('channel', $notification->channel)->value('is_enabled') === false) {
            $notification->update(['status' => 'failed']);

            return;
        }

        if ($notification->channel === 'push') {
            app(ApiServiceSettingsService::class)->applyRuntimeOverrides();
            $push->send($notification);
        }
        if (in_array($notification->channel, ['email', 'sms'], true)) {
            app(ApiServiceSettingsService::class)->applyRuntimeOverrides();
            $recipient = User::query()->findOrFail($notification->user_id);
            $message = $notification->event_type === 'verification.activated' ? 'Your LawQik lawyer profile is active. Sign in to manage your services and accept consultations.' : 'You have a new LawQik update. Open LawQik to view it.';
            if ($notification->channel === 'email') {
                if (! $recipient->email_verified_at || ! $recipient->email || in_array(config('mail.default'), ['log', 'array'], true)) {
                    $notification->update(['status' => 'failed']);

                    return;
                }
                $announcement = ($notification->data['sent_by_admin'] ?? false) && ! ($notification->data['mirrored_delivery'] ?? false);
                if ($notification->event_type === 'community.answer') {
                    $reply = DB::table('community_responses as r')
                        ->join('community_posts as q', 'q.id', '=', 'r.post_id')
                        ->join('lawyer_profiles as l', 'l.user_id', '=', 'r.user_id')
                        ->where('l.verification_status', 'approved')->where('l.is_active', true)
                        ->where('r.id', $notification->data['answer_id'])->where('q.id', $notification->data['post_id'])
                        ->where('q.user_id', $recipient->id)->where('q.section', 'advice')
                        ->whereNull('q.hidden_at')->whereNull('r.hidden_at')
                        ->first(['q.title', 'q.id', 'r.body', 'l.display_name']);
                    if (! $reply) {
                        $notification->update(['status' => 'failed']);

                        return;
                    }
                    $message = "Your question: {$reply->title}\n\nAnswered by {$reply->display_name}\n\n{$reply->body}\n\n"
                        ."Read the discussion: https://lawqik.com/qa/{$reply->id}/\n"
                        .'You can also open My Questions in the LawQik app.';
                }
                Mail::purge(config('mail.default'));
                Mail::raw($announcement ? $notification->body : $message,
                    fn ($mail) => $mail->to($recipient->email)->subject(($announcement || $notification->event_type === 'community.answer') ? $notification->title : 'LawQik update'));
            } else {
                Http::withToken((string) config('services.otp.sms_api_key'))->withoutRedirecting()->timeout(10)
                    ->post(config('services.otp.sms_endpoint'), ['to' => $recipient->phone_e164, 'message' => $message])->throw();
            }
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
