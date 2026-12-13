<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiConversation */
class AiConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'language' => $this->language,
            'title' => $this->title,
            'status' => $this->status,
            'followup_limit' => $this->followup_limit,
            'message_count' => $this->message_count,
            'created_at' => $this->created_at,
        ];
    }
}
