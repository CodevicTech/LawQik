<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CloudinaryStorage
{
    private const PREFIX = 'cloudinary:';

    public static function enabled(): bool
    {
        return config('services.cloudinary.driver') === 'cloudinary';
    }

    public static function remote(string $path): bool
    {
        return str_starts_with($path, self::PREFIX);
    }

    private function credentials(): array
    {
        $cloud = config('services.cloudinary.cloud');
        $key = config('services.cloudinary.key');
        $secret = config('services.cloudinary.secret');
        if (! preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', (string) $cloud) || ! filled($key) || ! filled($secret)) {
            throw ApiException::unavailable('Cloudinary credentials are missing or invalid.');
        }

        return [$cloud, $key, $secret];
    }

    private function send(string $kind, string $action, string $id, ?string $contents = null, string $extension = 'txt'): array
    {
        [$cloud,$key,$secret] = $this->credentials();
        $params = ['public_id' => $id, 'timestamp' => (string) time(), 'type' => $kind === 'raw' ? 'authenticated' : 'upload'];
        if ($action === 'upload') {
            $params['overwrite'] = 'false';
        } else {
            $params['invalidate'] = 'true';
        }
        ksort($params);
        $pairs = [];
        foreach ($params as $name => $value) {
            $pairs[] = $name.'='.$value;
        }
        $params['signature'] = hash('sha256', implode('&', $pairs).$secret);
        $params['api_key'] = $key;
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(45);
        if ($contents !== null) {
            $http->attach('file', $contents, 'asset.'.$extension);
        } else {
            $http->asForm();
        }
        $response = $http->post("https://api.cloudinary.com/v1_1/$cloud/$kind/$action", $params);
        if (! $response->successful()) {
            throw ApiException::unavailable('Cloudinary could not process the file. Check storage credentials and upload limits.');
        }
        $data = $response->json();
        if ($action === 'upload' && (($data['public_id'] ?? null) !== $id || ($data['type'] ?? null) !== $params['type'] || ! empty($data['existing']))) {
            throw ApiException::unavailable('Cloudinary did not confirm the requested file and access type.');
        }

        return $data;
    }

    public function publicImage(UploadedFile $file): array
    {
        $id = 'lawqik/public/'.Str::ulid();
        $result = $this->send('image', 'upload', $id, $file->get(), $file->extension());
        $url = $result['secure_url'] ?? '';
        if (! str_starts_with($url, 'https://res.cloudinary.com/')) {
            throw ApiException::unavailable('Cloudinary returned an unexpected image URL.');
        }

        return [$id, $url];
    }

    public function uploadPrivate(string $contents): string
    {
        // Laravel encrypted strings are Base64 text. Cloudinary rejects binary .bin uploads.
        $id = 'lawqik/private/'.Str::ulid().'.txt';
        // Bind the encrypted contents to this object to prevent file substitution.
        $this->send('raw', 'upload', $id, Crypt::encryptString($id."\n".$contents));

        return self::PREFIX.$id;
    }

    public function writeText(string $path, string $text): string
    {
        if (self::enabled()) {
            return $this->uploadPrivate($text);
        }
        if (! Storage::disk(config('document.disk', 'private'))->put($path, $text, 'private')) {
            throw ApiException::unavailable('Unable to store the document.');
        }

        return $path;
    }

    private function identifier(string $path): string
    {
        $id = substr($path, strlen(self::PREFIX));
        abort_unless(preg_match('~^lawqik/private/[A-Za-z0-9]{26}\.(?:txt|bin)$~D', $id), 404);

        return $id;
    }

    public function read(string $path): ?string
    {
        if (! self::remote($path)) {
            $disk = Storage::disk(config('document.disk', 'private'));

            return $disk->exists($path) ? $disk->get($path) : null;
        }
        [$cloud,,$secret] = $this->credentials();
        $id = $this->identifier($path);
        $signature = substr(strtr(base64_encode(hash('sha256', $id.$secret, true)), '+/', '-_'), 0, 8);
        $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(45)
            ->get("https://res.cloudinary.com/$cloud/raw/authenticated/s--$signature--/$id");
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw ApiException::unavailable('Cloudinary file retrieval failed.');
        }
        $plain = Crypt::decryptString($response->body());
        if (! str_starts_with($plain, $id."\n")) {
            throw ApiException::unavailable('File integrity check failed.');
        }

        return substr($plain, strlen($id) + 1);
    }

    public function download(string $path, string $filename, ?string $inlineMime = null): StreamedResponse
    {
        $data = $this->read($path);
        if ($data === null) {
            throw ApiException::notFound('The requested file no longer exists.');
        }

        return response()->streamDownload(static function () use ($data) {
            echo $data;
        }, $filename, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Type' => $inlineMime ?? 'application/octet-stream',
        ], $inlineMime ? 'inline' : 'attachment');
    }

    public function remove(string $path, ?string $localDisk = null): void
    {
        if (! self::remote($path)) {
            Storage::disk($localDisk ?? config('document.disk', 'private'))->delete($path);

            return;
        }
        $response = $this->send('raw', 'destroy', $this->identifier($path));
        if (! in_array($response['result'] ?? null, ['ok', 'not found'], true)) {
            throw ApiException::unavailable('Cloudinary did not confirm deletion.');
        }
    }

    public function check(?string &$stage = null): void
    {
        $stage = 'upload';
        $text = Str::random(32);
        $path = $this->uploadPrivate($text);
        try {
            $stage = 'download and decryption';
            if ($this->read($path) !== $text) {
                throw ApiException::unavailable('Cloudinary verification failed.');
            }
        } finally {
            try {
                $this->remove($path);
            } catch (\Throwable $error) {
                $stage = 'test file deletion';
                throw $error;
            }
        }
    }
}
