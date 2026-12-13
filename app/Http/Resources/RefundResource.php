<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Refund */
class RefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'payment_id' => $this->payment_id,
            'consultation_id' => $this->consultation_id,
            'service_order_id' => $this->service_order_id,
            'amount_minor' => $this->amount_minor,
            'currency' => $this->currency,
            'reason' => $this->reason,
            'status' => $this->status,
            'provider_refund_id' => $this->provider_refund_id,
            'created_at' => $this->created_at,
            'processed_at' => $this->processed_at,
        ];
    }
}
