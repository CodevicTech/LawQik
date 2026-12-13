<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ServiceFee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ServiceFee */
class ServiceFeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'service_type' => $this->service_type,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'title' => $this->title,
            'description' => $this->description,
            'amount_minor' => $this->amount_minor,
            'tax_minor' => $this->tax_minor,
            'total_minor' => $this->total_minor,
            'currency' => $this->currency,
            'followup_limit' => $this->followup_limit,
            'response_deadline_hours' => $this->response_deadline_hours,
            'delivery_deadline_hours' => $this->delivery_deadline_hours,
            'is_active' => $this->is_active,
        ];
    }
}
