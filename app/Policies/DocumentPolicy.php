<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class DocumentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id || $user->hasAnyRole(['admin', 'staff', 'finance']);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id || $user->hasRole('admin');
    }
}
