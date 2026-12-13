<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use Illuminate\Database\Seeder;

class ConsultationPackageSeeder extends Seeder
{
    public function run(): void
    {
        $prices = [
            'chat' => [15 => 49900, 30 => 99800, 45 => 149700],
            'voice' => [15 => 79900, 30 => 159800, 45 => 239700],
            'video' => [15 => 99900, 30 => 199800, 45 => 299700],
        ];

        foreach ($prices as $code => $durations) {
            $type = ConsultationType::query()->where('code', $code)->firstOrFail();

            foreach ($durations as $duration => $priceMinor) {
                ConsultationPackage::query()->updateOrCreate(
                    [
                        'consultation_type_id' => $type->id,
                        'duration_minutes' => $duration,
                    ],
                    [
                        'price_minor' => $priceMinor,
                        'currency' => 'INR',
                        'followup_limit' => null,
                        'includes_written_summary' => false,
                        'sort_order' => $duration,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
