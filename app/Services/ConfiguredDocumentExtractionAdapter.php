<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ConfiguredDocumentExtractionAdapter implements DocumentExtractionAdapter
{
    public function extract(Attachment $attachment): array
    {
        if (! in_array((string) $attachment->mime_type, (array) config('document_analysis.allowed_mimes', []), true)) {
            return $this->failed('This file type cannot be analysed.');
        }

        $driver = (string) config('document_analysis.extraction_driver', '');
        $url = (string) config('document_analysis.extraction_url', '');
        $apiKey = (string) config('document_analysis.extraction_api_key', '');

        if ($driver !== 'external' || $url === '' || $apiKey === '') {
            return $this->failed('Text extraction is not configured for this document. No analysis was generated.');
        }

        $disk = (string) config('document.disk', 'private');

        if (! Storage::disk($disk)->exists($attachment->disk_path)) {
            return $this->failed('The uploaded document no longer exists.');
        }

        $response = Http::withToken($apiKey)
            ->timeout((int) config('document_analysis.timeout_seconds', 60))
            ->attach('file', Storage::disk($disk)->get($attachment->disk_path), $attachment->original_file_name)
            ->post($url);

        if (! $response->successful()) {
            return $this->failed('The document could not be read. No analysis was generated.');
        }

        $text = trim((string) data_get($response->json(), 'text', ''));

        if ($text === '') {
            return $this->failed('No readable text was found in the document. No analysis was generated.');
        }

        return [
            'status' => 'success',
            'text' => $text,
            'error' => null,
            'metadata' => [
                'driver' => $driver,
                'characters' => mb_strlen($text),
            ],
        ];
    }

    /**
     * @return array{status: string, text: string, error: string|null, metadata: array<string, mixed>}
     */
    private function failed(string $reason): array
    {
        return [
            'status' => 'extraction_failed',
            'text' => '',
            'error' => $reason,
            'metadata' => [],
        ];
    }
}
