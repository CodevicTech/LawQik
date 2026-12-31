<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LawyerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LawyerProfile */
class LawyerProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $own = $request->user()?->id === $this->user_id;
        $avatar = $this->relationLoaded('user') && $this->user?->relationLoaded('avatar') ? $this->user->avatar : null;

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'display_name' => $this->display_name,
            'public_phone' => $this->when($own || ($this->is_active && $this->verification_status === 'approved'), $this->public_phone),
            'high_court' => $this->high_court,
            'court_district_id' => $this->court_district_id,
            'court_district' => $this->court_district_id ? $this->courtDistrict?->name : null,
            'court_state_id' => $this->courtDistrict?->state_id ?? $this->practice_state_id,
            'district_name' => $this->courtDistrict?->name ?? $this->practiceCity?->district?->name,
            'state_name' => $this->practiceState?->name ?? $this->courtDistrict?->state?->name,
            'practice_courts' => $this->practice_courts ?? [],
            'bio' => $this->bio,
            'bar_council' => $this->when($own, $this->bar_council),
            'bar_registration_number' => $this->when($own, $this->bar_registration_number),
            'enrollment_year' => $this->when($own, $this->enrollment_year),
            'experience_years' => $this->experience_years,
            'average_rating' => $this->average_rating,
            'reviews_count' => $this->reviews_count ?? $this->total_reviews ?? 0,
            'total_reviews' => $this->reviews_count ?? $this->total_reviews ?? 0,
            'total_consultations' => $this->total_consultations ?? 0,
            'verification_status' => $this->verification_status,
            'is_active' => $this->is_active,
            'accepts_instant' => $this->accepts_instant,
            'consultation_modes' => $this->consultation_modes,
            'median_accept_seconds' => $this->median_accept_seconds,
            'is_online' => $this->resource->isOnline(),
            'can_consult_now' => $this->resource->isOnline() && $this->accepts_instant
                && $this->presence->auto_assign_enabled && $this->presence->current_load < $this->presence->max_concurrent,
            'is_saved' => (bool) ($this->is_saved ?? false),
            'profile_photo_url' => $avatar && ! $avatar->is_private ? url($avatar->disk_path) : null,
            'user' => $this->whenLoaded('user', fn () => $own ? new UserResource($this->user) : $this->user->only('name')),
            'practice_state' => $this->whenLoaded('practiceState', fn () => $this->practiceState->only('id', 'name')),
            'practice_city' => $this->whenLoaded('practiceCity', fn () => $this->practiceCity->only('id', 'name')),
            'languages' => $this->whenLoaded('languages', fn () => $this->languages->pluck('language_code')),
            'expertise' => $this->whenLoaded('expertise', fn () => $this->expertise->filter(fn ($item) => $item->is_active)->map(fn ($item) => [
                'subcategory_id' => $item->subcategory_id,
                'subcategory_name' => $item->relationLoaded('subcategory') ? $item->subcategory?->name : null,
                'is_primary' => $item->is_primary,
            ])->values()),
        ];
    }
}
