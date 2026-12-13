<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WrittenAdviceMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WrittenAdviceMessage */
class WrittenAdviceMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'sender_id' => $this->sender_id,
            'sender_role' => $this->sender_role,
            'kind' => $this->kind,
            'body' => $this->body,
            'attachment_id' => $this->attachment_id,
            'is_read' => $this->is_read,
            'created_at' => $this->created_at,
        ];
    }
}
