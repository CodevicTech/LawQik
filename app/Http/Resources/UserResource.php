<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'created_at' => $this->created_at,
            'public_id' => $this->public_id,
            'account_type' => $this->account_type,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone_e164' => $this->phone_e164,
            'status' => $this->status,
            'preferred_language' => $this->preferred_language,
            'timezone' => $this->timezone,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'profile_photo_url' => $this->whenLoaded('avatar', function (): ?string {
                if ($this->avatar?->purpose === 'client_profile_photo' && $this->avatar->uploaded_by === $this->id) {
                    return URL::temporarySignedRoute('profile.photo', now()->addHour(), ['attachment' => $this->avatar]);
                }

                return $this->avatar && ! $this->avatar->is_private ? url($this->avatar->disk_path) : null;
            }),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->all()),
        ];
    }
}
