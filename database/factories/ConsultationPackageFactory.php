<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultationPackage>
 */
class ConsultationPackageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'consultation_type_id' => ConsultationType::query()->where('code', 'video')->firstOrFail()->id,
            'duration_minutes' => 30,
            'price_minor' => 199800,
            'currency' => 'INR',
            'followup_limit' => 2,
            'includes_written_summary' => false,
            'sort_order' => 30,
            'is_active' => true,
        ];
    }
}
