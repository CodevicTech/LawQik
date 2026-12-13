<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CustomerProfile;
use App\Models\User;

class CustomerProfilePolicy
{
    public function view(User $user, CustomerProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }

    public function update(User $user, CustomerProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }
}
