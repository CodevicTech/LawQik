<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendOtpCode;
use App\Models\OtpVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    /**
     * @return array{destination: string, channel: string, expires_in: int, code: ?string}
     */
    public function send(string $destination, string $channel, string $purpose): array
    {
        $recent = OtpVerification::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->where('created_at', '>', now()->subSeconds((int) config('otp.resend_seconds', 60)))
            ->exists();

        if ($recent) {
            throw ApiException::conflict(
                'Please wait before requesting another OTP.',
                'OTP_RESEND_TOO_SOON',
            );
        }

        $code = str_pad((string) random_int(0, 999999), (int) config('otp.length', 6), '0', STR_PAD_LEFT);
        $ttl = (int) config('otp.ttl_seconds', 300);

        DB::transaction(function () use ($destination, $channel, $purpose, $code, $ttl): void {
            OtpVerification::query()
                ->where('destination', $destination)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->delete();

            OtpVerification::query()->create([
                'user_id' => $this->findUser($destination, $channel)?->id,
                'channel' => $channel,
                'destination' => $destination,
                'purpose' => $purpose,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'max_attempts' => (int) config('otp.max_attempts', 5),
                'expires_at' => now()->addSeconds($ttl),
            ]);
        });

        dispatch(new SendOtpCode($destination, $channel, $code));

        return [
            'destination' => $destination,
            'channel' => $channel,
            'expires_in' => $ttl,
            'code' => config('otp.expose_in_response') ? $code : null,
        ];
    }

    public function verify(string $destination, string $code, string $purpose): User
    {
        $verification = OtpVerification::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($verification === null || $verification->expires_at->isPast()) {
            throw ApiException::badRequest('The OTP is invalid or has expired.', 'OTP_INVALID');
        }

        if ($verification->attempts >= $verification->max_attempts) {
            throw ApiException::badRequest('Too many OTP attempts.', 'OTP_ATTEMPTS_EXCEEDED');
        }

        $verification->increment('attempts');

        if (! Hash::check($code, $verification->code_hash)) {
            throw ApiException::badRequest('The OTP is invalid or has expired.', 'OTP_INVALID');
        }

        $user = $this->findUser($destination, $verification->channel);

        DB::transaction(function () use ($verification, $user): void {
            $verification->update(['consumed_at' => now()]);

            if ($user !== null) {
                $user->update([
                    ($user->email === $verification->destination ? 'email_verified_at' : 'phone_verified_at') => now(),
                    ...($user->status === 'pending' ? ['status' => 'active'] : []),
                ]);
            }
        });

        if ($user === null) {
            throw ApiException::badRequest('No account found for this destination.', 'OTP_DESTINATION_NOT_FOUND');
        }

        return $user->fresh();
    }

    private function findUser(string $destination, string $channel): ?User
    {
        return User::query()
            ->when($channel === 'email', fn ($query) => $query->where('email', $destination))
            ->when($channel === 'sms', fn ($query) => $query->where('phone_e164', $destination))
            ->first();
    }
}
