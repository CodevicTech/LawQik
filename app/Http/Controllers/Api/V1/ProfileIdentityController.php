<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\User;
use App\Services\CloudinaryStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileIdentityController extends Controller
{
    public function photo(Attachment $attachment): StreamedResponse
    {
        abort_unless($attachment->purpose === 'client_profile_photo' && in_array($attachment->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        if (CloudinaryStorage::remote($attachment->disk_path)) {
            return app(CloudinaryStorage::class)->download($attachment->disk_path, 'profile-photo', $attachment->mime_type);
        }

        return Storage::disk('local')->response($attachment->disk_path, null, [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096']]);
        $file = $request->file('photo');
        $path = CloudinaryStorage::enabled() ? app(CloudinaryStorage::class)->uploadPrivate($file->get()) : $file->store('profile-photos', 'local');
        if (! $path) {
            return ApiResponse::error('PHOTO_FAILED', 'Could not store your photo.', [], 503);
        }

        try {
            $oldPath = DB::transaction(function () use ($request, $file, $path): ?string {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                $previous = $user->avatar;
                $photo = Attachment::query()->create([
                    'purpose' => 'client_profile_photo',
                    'uploaded_by' => $user->id,
                    'disk_path' => $path,
                    'original_file_name' => basename($path),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                    'is_private' => true,
                ]);
                $user->avatar()->associate($photo);
                $user->save();
                if ($previous?->purpose === 'client_profile_photo' && $previous->uploaded_by === $user->id) {
                    $previous->delete();

                    return $previous->disk_path;
                }

                return null;
            });
        } catch (Throwable $error) {
            app(CloudinaryStorage::class)->remove($path, 'local');
            throw $error;
        }
        if ($oldPath) {
            app(CloudinaryStorage::class)->remove($oldPath, 'local');
        }

        return ApiResponse::success(null, 'Photo saved.');
    }

    private function email(Request $request): string
    {
        return $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user())],
        ])['email'];
    }

    public function send(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $user = $request->user();
        $key = 'profile-email:'.$user->id;
        if (config('mail.default') !== 'smtp' || ! config('mail.mailers.smtp.host')) {
            return ApiResponse::error('MAIL_DISABLED', 'Email verification is unavailable. Please contact support.', [], 503);
        }
        if (! Cache::add($key.':cooldown', true, 60)) {
            return ApiResponse::error('WAIT', 'Wait one minute before requesting another code.', [], 429);
        }
        $code = (string) random_int(100000, 999999);
        try {
            Mail::mailer('smtp')->raw("Your LawQik email verification code is {$code}. It expires in 10 minutes. Never share it.", fn ($message) => $message->to($email)->subject('Verify your LawQik email'));
        } catch (Throwable) {
            return ApiResponse::error('MAIL_FAILED', 'Could not send the code. Try again in a minute.', [], 503);
        }
        Cache::put($key, [
            'email' => $email, 'original' => $user->email, 'hash' => Hash::make($code),
            'remaining' => 5, 'expires' => now()->addMinutes(10)->timestamp,
        ], 600);

        return ApiResponse::success(null, 'Verification code sent.');
    }

    public function verify(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $code = $request->validate(['code' => ['required', 'string', 'digits:6']])['code'];

        return DB::transaction(function () use ($request, $email, $code): JsonResponse {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $key = 'profile-email:'.$user->id;
            $entry = Cache::get($key);
            $ttl = ($entry['expires'] ?? 0) - now()->timestamp;
            if ($ttl <= 0 || $entry['original'] !== $user->email || $entry['email'] !== $email) {
                return ApiResponse::error('EXPIRED', 'Request a new code for this email.', [], 422);
            }
            if (! Hash::check($code, $entry['hash'])) {
                if (--$entry['remaining'] > 0) {
                    Cache::put($key, $entry, $ttl);
                } else {
                    Cache::forget($key);
                }

                return ApiResponse::error('INVALID_CODE', $entry['remaining'] ? 'Incorrect verification code.' : 'Too many attempts. Request another code.', [], 422);
            }
            $user->update(['email' => $email, 'email_verified_at' => now()]);
            Cache::forget($key);

            return ApiResponse::success(null, 'Email verified.');
        });
    }
}
