<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\HomepageBanner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HomepageBanner */
class HomepageBannerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'image_url' => str_starts_with($this->image_url, '/assets/img/') ? secure_url($this->image_url) : $this->image_url,
            'link_url' => $this->link_url,
            'placement' => $this->placement,
            'sort_order' => $this->sort_order,
        ];
    }
}
