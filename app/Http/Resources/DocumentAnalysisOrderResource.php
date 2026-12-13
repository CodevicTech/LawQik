<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DocumentAnalysisOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DocumentAnalysisOrder */
class DocumentAnalysisOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'language' => $this->language,
            'lawyer_review_requested' => $this->lawyer_review_requested,
            'status' => $this->status,
            'failure_reason' => $this->failure_reason,
            'retention_until' => $this->retention_until,
            'completed_at' => $this->completed_at,
            'result' => $this->whenLoaded('result', fn () => new DocumentAnalysisResultResource($this->result)),
            'created_at' => $this->created_at,
        ];
    }
}
