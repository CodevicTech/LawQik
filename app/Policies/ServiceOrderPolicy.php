<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServiceOrder;
use App\Models\User;

class ServiceOrderPolicy
{
    public function view(User $user, ServiceOrder $serviceOrder): bool
    {
        return $serviceOrder->customer_id === $user->id
            || $user->hasAnyRole(['admin', 'staff', 'finance']);
    }

    public function pay(User $user, ServiceOrder $serviceOrder): bool
    {
        return $serviceOrder->customer_id === $user->id;
    }
}
