<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOtpCode implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $destination,
        public readonly string $channel,
        public readonly string $code,
    ) {}

    public function handle(): void
    {
        $message = 'Your LawQik verification code is '.$this->code.'.';
        if ($this->channel === 'email' && config('mail.default') !== 'log') {
            Mail::raw($message, fn ($mail) => $mail->to($this->destination)->subject('LawQik verification code'));

            return;
        }

        if ($this->channel === 'sms' && config('services.otp.sms_endpoint')) {
            $response = Http::withToken((string) config('services.otp.sms_api_key'))
                ->withoutRedirecting()->timeout(10)
                ->post(config('services.otp.sms_endpoint'), ['to' => $this->destination, 'message' => $message]);
            if (! $response->successful()) {
                throw new \RuntimeException('SMS gateway rejected the verification message.');
            }

            return;
        }

        if (app()->environment('production')) {
            throw new \RuntimeException('Configure a delivery provider for verification codes.');
        }

        Log::channel(config('otp.channels.'.$this->channel.'.driver', 'log'))->info('OTP delivery', [
            'channel' => $this->channel,
            'destination' => $this->destination,
            'code' => $this->code,
        ]);
    }
}
