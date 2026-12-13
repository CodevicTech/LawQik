<?php

declare(strict_types=1);

use App\Models\Consultation;
use App\Models\LawyerProfile;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('customer.{userId}', function ($user, int $userId): bool {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('lawyer.{lawyerProfileId}', function ($user, int $lawyerProfileId): bool {
    return LawyerProfile::query()
        ->where('id', $lawyerProfileId)
        ->where('user_id', $user->id)
        ->exists();
});

Broadcast::channel('consultation.{consultationId}', function ($user, int $consultationId): bool {
    $consultation = Consultation::query()->find($consultationId);

    if ($consultation === null) {
        return false;
    }

    return $consultation->customer_id === $user->id
        || $consultation->lawyerProfile?->user_id === $user->id;
});

Broadcast::channel('lawyers', function ($user): array {
    return [
        'id' => $user->id,
        'name' => $user->name,
    ];
});
