<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LawyerPhoto
{
    public const RULES = ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'];

    public function replace(User $user, ?UploadedFile $file): void
    {
        if (! $file) {
            return;
        }
        $contents = null;
        if (CloudinaryStorage::enabled()) {
            [, $path] = app(CloudinaryStorage::class)->publicImage($file);
        } else {
            $contents = $file->get();
            if ($contents === false || $contents === '') {
                throw ApiException::unavailable('Unable to read profile photo.');
            }
            $path = 'storage/object/lawyer-photos/'.Str::uuid().'.'.$file->extension();
        }
        DB::transaction(function () use ($user, $file, $path, $contents): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $previous = $owner->avatar;
            $photo = Attachment::query()->create([
                'purpose' => 'lawyer_profile_photo', 'uploaded_by' => $owner->id,
                'disk_path' => $path, 'original_file_name' => basename($path),
                'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize(),
                'checksum_sha256' => hash_file('sha256', $file->getRealPath()), 'is_private' => false,
            ]);
            if ($contents !== null) {
                DB::table('lawyer_photo_contents')->insert([
                    'attachment_id' => $photo->id, 'image_base64' => base64_encode($contents),
                ]);
            }
            $user->avatar()->associate($photo);
            $user->save();
            if ($previous?->purpose === 'lawyer_profile_photo' && $previous->uploaded_by === $user->id) {
                $previous->delete();
                DB::table('lawyer_photo_contents')->where('attachment_id', $previous->id)->delete();
            }
        });
    }
}
