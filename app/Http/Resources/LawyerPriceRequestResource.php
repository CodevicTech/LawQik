<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LawyerPriceChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LawyerPriceChangeRequest */
class LawyerPriceRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'consultation_type_code' => $this->whenLoaded('consultationType', fn () => $this->consultationType?->code),
            'duration_minutes' => (int) $this->duration_minutes,
            'current_amount_minor' => $this->current_amount_minor === null ? null : (int) $this->current_amount_minor,
            'requested_amount_minor' => (int) $this->requested_amount_minor,
            'currency' => (string) $this->currency,
            'status' => (string) $this->status,
            'lawyer_notes' => $this->lawyer_notes,
            'admin_notes' => $this->admin_notes,
            'reviewed_at' => $this->reviewed_at?->toJSON(),
            'created_at' => $this->created_at?->toJSON(),
        ];
    }
}
