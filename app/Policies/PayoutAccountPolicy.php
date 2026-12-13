<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PayoutAccount;
use App\Models\User;

class PayoutAccountPolicy
{
    public function manage(User $user, PayoutAccount $account): bool
    {
        return $account->lawyerProfile?->user_id === $user->id;
    }
}
