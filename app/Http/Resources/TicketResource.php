<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ticket */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'subject' => $this->subject,
            'category' => $this->category,
            'status' => $this->status,
            'priority' => $this->priority,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'messages' => $this->whenLoaded('messages', fn () => $this->messages
                ->filter(fn ($message) => ! $message->is_internal || $request->user()?->hasAnyRole(['admin', 'staff']))
                ->map(fn ($message) => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'sender_id' => $message->sender_id,
                    'from_requester' => $message->sender_id === $this->user_id,
                    'is_internal' => $message->is_internal,
                    'created_at' => $message->created_at,
                ])->values()->all()),
        ];
    }
}
