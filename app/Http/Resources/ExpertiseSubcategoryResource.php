<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExpertiseSubcategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ExpertiseSubcategory */
class ExpertiseSubcategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'category' => new ExpertiseCategoryResource($this->whenLoaded('category')),
        ];
    }
}
