<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExpertiseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ExpertiseCategory */
class ExpertiseCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'icon_path' => $this->icon_path,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'subcategories' => ExpertiseSubcategoryResource::collection($this->whenLoaded('subcategories')),
        ];
    }
}
