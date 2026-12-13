<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DraftingVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DraftingVersion */
class DraftingVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'version_number' => $this->version_number,
            'author_role' => $this->author_role,
            'is_approved' => $this->is_approved,
            'approved_at' => $this->approved_at,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
