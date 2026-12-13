<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Consultation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Consultation */
class ConsultationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'customer_id' => $this->customer_id,
            'lawyer_profile_id' => $this->lawyer_profile_id,
            'consultation_type_id' => $this->consultation_type_id,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'document_support' => str_starts_with((string) data_get($this->metadata, 'notes'), 'Legal Document Support · '),
            'mode' => $this->mode,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at,
            'accepted_at' => $this->accepted_at,
            'written_summary' => data_get($this->metadata, 'written_summary'),
            'callback_requested_at' => data_get($this->metadata, 'callback_requested_at'),
            'missed_at' => data_get($this->metadata, 'missed_at'),
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'expires_at' => $this->expires_at,
            'expected_duration_minutes' => $this->expected_duration_minutes,
            'billed_minutes' => $this->billed_minutes,
            'total_minor' => $this->total_minor,
            'tax_minor' => $this->tax_minor,
            'platform_commission_minor' => $this->platform_commission_minor,
            'lawyer_payout_minor' => $this->lawyer_payout_minor,
            'currency' => $this->currency,
            'cancellation_reason' => $this->cancellation_reason,
            'customer' => new UserResource($this->whenLoaded('customer')),
            'lawyer' => new LawyerProfileResource($this->whenLoaded('lawyerProfile')),
            'type' => $this->whenLoaded('consultationType', fn () => [
                'id' => $this->consultationType->id,
                'code' => $this->consultationType->code,
                'name' => $this->consultationType->name,
            ]),
            'subcategory' => $this->whenLoaded('subcategory', fn () => [
                'id' => $this->subcategory->id,
                'name' => $this->subcategory->name,
            ]),
            'offers' => ConsultationOfferResource::collection($this->whenLoaded('offers')),
        ];
    }
}
