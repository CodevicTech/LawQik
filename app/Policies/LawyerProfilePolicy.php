<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LawyerProfile;
use App\Models\User;

class LawyerProfilePolicy
{
    public function update(User $user, LawyerProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }

    public function submitVerification(User $user, LawyerProfile $profile): bool
    {
        return $user->id === $profile->user_id && $profile->verification_status !== 'approved';
    }

    public function review(User $user, LawyerProfile $profile): bool
    {
        return $user->hasAnyRole(['admin', 'staff']);
    }
}
