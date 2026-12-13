<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WrittenAdviceOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WrittenAdviceOrder */
class WrittenAdviceOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'service_order_id' => $this->service_order_id,
            'service_order_public_id' => $this->whenLoaded('serviceOrder', fn () => $this->serviceOrder?->public_id),
            'customer_id' => $this->customer_id,
            'lawyer_profile_id' => $this->lawyer_profile_id,
            'service_fee_id' => $this->service_fee_id,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'status' => $this->status,
            'language' => $this->language,
            'subject' => $this->subject,
            'question' => $this->question,
            'followup_limit' => $this->followup_limit,
            'followups_used' => $this->followups_used,
            'followups_remaining' => max(0, (int) $this->followup_limit - (int) $this->followups_used),
            'deliverable_attachment_id' => $this->deliverable_attachment_id,
            'price_snapshot' => $this->price_snapshot,
            'assigned_at' => $this->assigned_at,
            'response_deadline_at' => $this->response_deadline_at,
            'delivery_deadline_at' => $this->delivery_deadline_at,
            'delivered_at' => $this->delivered_at,
            'completed_at' => $this->completed_at,
            'cancelled_at' => $this->cancelled_at,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at,
            'subcategory' => $this->whenLoaded('subcategory', fn () => [
                'id' => $this->subcategory?->id,
                'name' => $this->subcategory?->name,
            ]),
            'lawyer' => $this->whenLoaded('lawyerProfile', fn () => $this->lawyerProfile === null ? null : [
                'id' => $this->lawyerProfile->id,
                'display_name' => $this->lawyerProfile->display_name,
            ]),
            'messages' => $this->whenLoaded('messages', fn () => WrittenAdviceMessageResource::collection($this->messages)),
            'service_order' => $this->whenLoaded('serviceOrder', fn () => new ServiceOrderResource($this->serviceOrder)),
        ];
    }
}
