<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'invoice_type' => $this->invoice_type,
            'consultation_id' => $this->consultation_id,
            'service_order_id' => $this->service_order_id,
            'amount_minor' => $this->amount_minor,
            'tax_minor' => $this->tax_minor,
            'currency' => $this->currency,
            'issued_at' => $this->issued_at,
        ];
    }
}
