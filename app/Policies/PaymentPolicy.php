<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): bool
    {
        return $payment->customer_id === $user->id
            || $user->hasAnyRole(['admin', 'finance']);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->hasAnyRole(['admin', 'finance']);
    }
}
