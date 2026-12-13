<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiCreditPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiCreditPackage */
class AiCreditPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'credits' => $this->credits,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'validity_days' => $this->validity_days,
            'sort_order' => $this->sort_order,
        ];
    }
}
