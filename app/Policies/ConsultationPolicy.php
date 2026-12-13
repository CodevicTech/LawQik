<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Consultation;
use App\Models\User;

class ConsultationPolicy
{
    public function view(User $user, Consultation $consultation): bool
    {
        return $consultation->customer_id === $user->id
            || $consultation->lawyerProfile?->user_id === $user->id
            || $user->hasAnyRole(['admin', 'staff', 'finance']);
    }

    public function respond(User $user, Consultation $consultation): bool
    {
        return $consultation->lawyerProfile?->user_id === $user->id;
    }

    public function cancel(User $user, Consultation $consultation): bool
    {
        return $consultation->customer_id === $user->id
            || $consultation->lawyerProfile?->user_id === $user->id;
    }

    public function message(User $user, Consultation $consultation): bool
    {
        return $this->view($user, $consultation);
    }
}
