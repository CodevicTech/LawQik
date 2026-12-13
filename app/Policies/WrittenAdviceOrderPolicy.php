<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WrittenAdviceOrder;

class WrittenAdviceOrderPolicy
{
    public function view(User $user, WrittenAdviceOrder $order): bool
    {
        return $order->customer_id === $user->id
            || $order->lawyerProfile?->user_id === $user->id
            || $user->hasAnyRole(['admin', 'staff', 'finance'])
            || ($order->status === WrittenAdviceOrder::STATUS_AWAITING_LAWYER && $user->hasRole('lawyer'));
    }

    public function accept(User $user, WrittenAdviceOrder $order): bool
    {
        return $user->hasRole('lawyer')
            && $order->status === WrittenAdviceOrder::STATUS_AWAITING_LAWYER
            && $order->lawyer_profile_id === null;
    }

    public function message(User $user, WrittenAdviceOrder $order): bool
    {
        return $this->view($user, $order);
    }

    public function deliver(User $user, WrittenAdviceOrder $order): bool
    {
        return $order->lawyerProfile?->user_id === $user->id;
    }

    public function complete(User $user, WrittenAdviceOrder $order): bool
    {
        return $order->customer_id === $user->id
            || $order->lawyerProfile?->user_id === $user->id
            || $user->hasAnyRole(['admin', 'staff']);
    }

    public function cancel(User $user, WrittenAdviceOrder $order): bool
    {
        return $order->customer_id === $user->id
            || $user->hasAnyRole(['admin', 'staff']);
    }

    public function dispute(User $user, WrittenAdviceOrder $order): bool
    {
        return $order->customer_id === $user->id
            || $order->lawyerProfile?->user_id === $user->id;
    }
}
