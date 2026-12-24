<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'consultation_id' => $this->consultation_id,
            'service_order_id' => $this->service_order_id,
            'customer_id' => $this->customer_id,
            'amount_minor' => $this->amount_minor,
            'tax_minor' => $this->tax_minor,
            'total_minor' => $this->total_minor,
            'refund_amount_minor' => $this->whenHas('refunded_minor', fn () => (int) $this->refunded_minor),
            'processing_minor' => $this->whenHas('processing_minor', fn () => (int) $this->processing_minor),
            'discount_minor' => $this->discount_minor,
            'coupon_id' => $this->coupon_id,
            'currency' => $this->currency,
            'provider' => $this->provider,
            'provider_order_id' => $this->provider_order_id,
            'provider_payment_id' => $this->provider_payment_id,
            'method' => $this->method,
            'status' => $this->status,
            'authorized_at' => $this->authorized_at,
            'captured_at' => $this->captured_at,
            'failed_at' => $this->failed_at,
            'metadata' => $this->metadata,
        ];
    }
}
