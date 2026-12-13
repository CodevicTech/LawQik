<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiMessage */
class AiMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'role' => $this->role,
            'body' => $this->body,
            'sources' => $this->sources,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
