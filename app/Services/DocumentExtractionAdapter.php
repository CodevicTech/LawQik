<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Attachment;

interface DocumentExtractionAdapter
{
    /**
     * @return array{status: string, text: string, error: string|null, metadata: array<string, mixed>}
     */
    public function extract(Attachment $attachment): array;
}
