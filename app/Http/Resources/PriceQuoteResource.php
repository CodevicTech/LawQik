<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PriceQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PriceQuote */
class PriceQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'consultation_type_id' => $this->consultation_type_id,
            'subcategory_id' => $this->subcategory_id,
            'duration_minutes' => $this->duration_minutes,
            'base_minor' => $this->base_minor,
            'tax_minor' => $this->tax_minor,
            'total_minor' => $this->total_minor,
            'currency' => $this->currency,
            'price_snapshot' => $this->price_snapshot,
            'expires_at' => $this->expires_at,
        ];
    }
}
