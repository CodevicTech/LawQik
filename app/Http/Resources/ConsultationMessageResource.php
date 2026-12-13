<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ConsultationMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConsultationMessage */
class ConsultationMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'consultation_id' => $this->consultation_id,
            'sender_type' => $this->sender_type,
            'sender_user_id' => $this->sender_user_id,
            'body' => $this->body,
            'attachment_id' => $this->attachment_id,
            'is_read' => $this->is_read,
            'sent_at' => $this->sent_at,
            'edited_at' => $this->edited_at,
        ];
    }
}
