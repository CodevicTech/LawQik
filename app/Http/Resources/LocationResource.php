<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\City;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin City */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'district' => $this->whenLoaded('district', fn () => ['id' => $this->district->id, 'name' => $this->district->name]),
            'state' => $this->whenLoaded('state', fn () => ['id' => $this->state->id, 'name' => $this->state->name, 'code' => $this->state->code]),
        ];
    }
}
