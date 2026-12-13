<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DraftingOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DraftingOrder */
class DraftingOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'draft_type' => $this->draft_type,
            'language' => $this->language,
            'status' => $this->status,
            'inputs' => $this->inputs,
            'failure_reason' => $this->failure_reason,
            'approved_at' => $this->approved_at,
            'delivered_at' => $this->delivered_at,
            'latest_version' => $this->whenLoaded('versions', fn () => $this->versions->sortByDesc('version_number')->first()
                ? new DraftingVersionResource($this->versions->sortByDesc('version_number')->first())
                : null),
            'created_at' => $this->created_at,
        ];
    }
}
