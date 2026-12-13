<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CustomerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CustomerProfile */
class CustomerProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date_of_birth' => $this->date_of_birth,
            'gender' => $this->gender,
            'address' => $this->address,
            'preferred_state_id' => $this->preferred_state_id,
            'preferred_city_id' => $this->preferred_city_id,
            'user' => new UserResource($this->whenLoaded('user')),
        ];
    }
}
