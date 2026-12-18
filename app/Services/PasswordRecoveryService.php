<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendOtpCode;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordRecoveryService
{
    public function __construct(private readonly AuthService $auth) {}

    public function begin(string $identifier): string
    {
        $challenge = (string) Str::uuid();
        $user = $this->auth->findByIdentifier($identifier);
        if ($user === null || ! $user->email || ! $user->phone_e164 || $user->hasAnyRole(['admin', 'staff', 'finance'])) {
            return $challenge;
        }

        return DB::transaction(function () use ($user, $challenge): string {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = DB::table('password_reset_challenges')->where('user_id', $user->id)->first();
            if ($existing !== null && Carbon::parse($existing->expires_at)->isAfter(now()->addMinutes(9))) {
                return $existing->id;
            }
            $emailCode = (string) random_int(100000, 999999);
            do {
                $smsCode = (string) random_int(100000, 999999);
            } while ($smsCode === $emailCode);

            DB::table('password_reset_challenges')->where('user_id', $user->id)->delete();
            DB::table('password_reset_challenges')->insert([
                'id' => $challenge, 'user_id' => $user->id,
                'email' => $user->email, 'phone' => $user->phone_e164,
                'email_code_hash' => Hash::make($emailCode), 'sms_code_hash' => Hash::make($smsCode),
                'expires_at' => now()->addMinutes(10),
            ]);
            SendOtpCode::dispatch($user->email, 'email', $emailCode)->afterCommit();
            SendOtpCode::dispatch($user->phone_e164, 'sms', $smsCode)->afterCommit();

            return $challenge;
        });
    }

    public function verify(string $challenge, string $emailCode, string $smsCode): string
    {
        $token = DB::transaction(function () use ($challenge, $emailCode, $smsCode): ?string {
            $row = DB::table('password_reset_challenges')->where('id', $challenge)->lockForUpdate()->first();
            if ($row === null || $row->reset_token_hash !== null || $row->attempts >= 5 || Carbon::parse($row->expires_at)->isPast()) {
                return null;
            }
            $emailMatches = Hash::check($emailCode, $row->email_code_hash);
            $smsMatches = Hash::check($smsCode, $row->sms_code_hash);
            if (! $emailMatches || ! $smsMatches) {
                DB::table('password_reset_challenges')->where('id', $challenge)->increment('attempts');

                return null;
            }
            $token = Str::random(64);
            DB::table('password_reset_challenges')->where('id', $challenge)->update([
                'reset_token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(10),
            ]);

            return $token;
        });

        return $token ?? throw ApiException::validation('The codes are invalid or have expired. Check both codes or request new ones.');
    }

    public function reset(string $challenge, string $token, string $password): void
    {
        $success = DB::transaction(function () use ($challenge, $token, $password): bool {
            $userId = DB::table('password_reset_challenges')->where('id', $challenge)->value('user_id');
            $user = $userId === null ? null : User::query()->lockForUpdate()->find($userId);
            $row = $user === null ? null : DB::table('password_reset_challenges')->where('id', $challenge)->lockForUpdate()->first();
            if ($row === null || $row->reset_token_hash === null || Carbon::parse($row->expires_at)->isPast()
                || ! hash_equals($row->reset_token_hash, hash('sha256', $token))
                || $row->email !== $user->email || $row->phone !== $user->phone_e164) {
                return false;
            }
            $user->update(['password' => $password, 'failed_login_attempts' => 0, 'locked_until' => null]);
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
            }
            DB::table('password_reset_challenges')->where('id', $challenge)->delete();

            return true;
        });
        if (! $success) {
            throw ApiException::validation('Your reset session has expired. Request new codes.');
        }
    }
}
