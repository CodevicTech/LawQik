<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DocumentService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function upload(User $user, UploadedFile $file, string $purpose, array $metadata = []): Attachment
    {
        $disk = (string) config('document.disk', 'private');
        $extension = $file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin';
        $path = sprintf('users/%d/%s/%s.%s', $user->id, Str::slug($purpose), (string) Str::ulid(), $extension);
        $checksum = hash_file('sha256', $file->getRealPath());

        return DB::transaction(function () use ($user, $file, $purpose, $metadata, $disk, $path, $checksum): Attachment {
            Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path), 'private');

            return Attachment::query()->create([
                'attachable_type' => $metadata['attachable_type'] ?? null,
                'attachable_id' => $metadata['attachable_id'] ?? null,
                'purpose' => $purpose,
                'disk_path' => $path,
                'original_file_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size_bytes' => $file->getSize(),
                'checksum_sha256' => $checksum,
                'scan_status' => 'pending',
                'uploaded_by' => $user->id,
                'is_private' => true,
            ]);
        });
    }

    public function signedUrl(Attachment $attachment): string
    {
        return URL::temporarySignedRoute(
            'api.v1.documents.download',
            now()->addMinutes((int) config('document.signed_url_ttl_minutes', 10)),
            ['document' => $attachment->public_id],
        );
    }

    public function download(Attachment $attachment)
    {
        if (! Storage::disk((string) config('document.disk', 'private'))->exists($attachment->disk_path)) {
            throw ApiException::notFound('The requested document no longer exists.');
        }

        return Storage::disk((string) config('document.disk', 'private'))->download(
            $attachment->disk_path,
            $attachment->original_file_name,
        );
    }

    public function delete(Attachment $attachment): void
    {
        DB::transaction(function () use ($attachment): void {
            Storage::disk((string) config('document.disk', 'private'))->delete($attachment->disk_path);
            $attachment->delete();
        });
    }
}
