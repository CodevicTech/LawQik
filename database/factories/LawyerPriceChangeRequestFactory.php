<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ConsultationType;
use App\Models\LawyerPriceChangeRequest;
use App\Models\LawyerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LawyerPriceChangeRequest>
 */
class LawyerPriceChangeRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lawyer_profile_id' => LawyerProfile::query()->inRandomOrder()->value('id') ?? 1,
            'consultation_type_id' => ConsultationType::query()->where('code', 'chat')->value('id') ?? 1,
            'duration_minutes' => 30,
            'current_amount_minor' => 100000,
            'requested_amount_minor' => 150000,
            'currency' => 'INR',
            'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
        ];
    }
}
