<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ConsultationOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConsultationOffer */
class ConsultationOfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'consultation_id' => $this->consultation_id,
            'lawyer_profile_id' => $this->lawyer_profile_id,
            'attempt_no' => $this->attempt_no,
            'status' => $this->status,
            'score' => $this->score,
            'offered_at' => $this->offered_at,
            'expires_at' => $this->expires_at,
            'responded_at' => $this->responded_at,
            'response_note' => $this->response_note,
            'lawyer' => new LawyerProfileResource($this->whenLoaded('lawyerProfile')),
            'consultation' => new ConsultationResource($this->whenLoaded('consultation')),
        ];
    }
}
