<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ServiceOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ServiceOrder */
class ServiceOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'service_type' => $this->service_type,
            'service_id' => $this->service_id,
            'status' => $this->status,
            'amount_minor' => $this->amount_minor,
            'tax_minor' => $this->tax_minor,
            'discount_minor' => $this->discount_minor,
            'total_minor' => $this->total_minor,
            'platform_commission_minor' => $this->platform_commission_minor,
            'lawyer_payout_minor' => $this->lawyer_payout_minor,
            'currency' => $this->currency,
            'price_snapshot' => $this->price_snapshot,
            'metadata' => $this->metadata,
            'paid_at' => $this->paid_at,
            'completed_at' => $this->completed_at,
            'cancelled_at' => $this->cancelled_at,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)),
            'invoice' => $this->whenLoaded('invoice', fn () => new InvoiceResource($this->invoice)),
        ];
    }
}
