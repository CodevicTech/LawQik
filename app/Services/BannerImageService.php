<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class BannerImageService
{
    public function __construct(private readonly AuditService $auditService) {}

    public function store(UploadedFile $file, ?User $actor = null): string
    {
        if (! $file->isValid() || ! in_array(strtolower((string) $file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw ApiException::validation('The banner image must be a JPG, PNG or WEBP image.', [
                'image_file' => ['The banner image must be a JPG, PNG or WEBP image.'],
            ]);
        }

        if (CloudinaryStorage::enabled()) {
            [$path,$url] = app(CloudinaryStorage::class)->publicImage($file);
        } else {
            $path = Storage::disk('object')->putFile('banners', $file, 'public');

            if (! is_string($path) || $path === '') {
                throw ApiException::badRequest('The banner image could not be stored.');
            }

            $url = (string) Storage::disk('object')->url($path);

        }
        $this->auditService->record(
            'banner.image.uploaded',
            'homepage_banners',
            null,
            null,
            ['path' => $path, 'url' => $url],
            $actor,
        );

        return $url;
    }
}
