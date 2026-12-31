<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class LawyerPhoto
{
    public const RULES = ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'];

    public function replace(User $user, ?UploadedFile $file): void
    {
        if (! $file) {
            return;
        }
        if (CloudinaryStorage::enabled()) {
            [, $path] = app(CloudinaryStorage::class)->publicImage($file);
        } else {
            $key = Storage::disk('object')->putFile('lawyer-photos', $file, 'public');
            if (! $key) {
                throw ApiException::unavailable('Unable to store profile photo.');
            }
            $path = 'storage/object/'.$key;
        }
        $previous = $user->avatar;
        $photo = Attachment::query()->create([
            'purpose' => 'lawyer_profile_photo', 'uploaded_by' => $user->id,
            'disk_path' => $path, 'original_file_name' => basename($path),
            'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize(),
            'checksum_sha256' => hash_file('sha256', $file->getRealPath()), 'is_private' => false,
        ]);
        $user->avatar()->associate($photo);
        $user->save();
        if ($previous?->purpose === 'lawyer_profile_photo' && $previous->uploaded_by === $user->id) {
            $previous->delete();
        }
    }
}
