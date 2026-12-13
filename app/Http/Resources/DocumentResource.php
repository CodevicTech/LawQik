<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attachment */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'purpose' => $this->purpose,
            'original_file_name' => $this->original_file_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'scan_status' => $this->scan_status,
            'is_private' => $this->is_private,
            'created_at' => $this->created_at,
            'url' => $this->when(isset($this->signedUrl), fn () => $this->signedUrl),
        ];
    }
}
