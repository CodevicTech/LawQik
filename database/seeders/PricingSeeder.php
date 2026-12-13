<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CommissionRule;
use App\Models\ConsultationType;
use App\Models\PriceRule;
use App\Models\TaxRule;
use Illuminate\Database\Seeder;

class PricingSeeder extends Seeder
{
    public function run(): void
    {
        $effectiveFrom = '2020-01-01 00:00:00+00';
        $amounts = ['chat' => 49900, 'voice' => 79900, 'video' => 99900];

        foreach ($amounts as $code => $amountMinor) {
            $type = ConsultationType::query()->where('code', $code)->firstOrFail();

            PriceRule::query()->updateOrCreate(
                [
                    'scope_type' => 'global',
                    'scope_id' => null,
                    'consultation_type_id' => $type->id,
                    'duration_minutes' => $type->initial_minutes,
                    'effective_from' => $effectiveFrom,
                ],
                [
                    'amount_minor' => $amountMinor,
                    'currency' => 'INR',
                    'effective_to' => null,
                    'is_active' => true,
                ],
            );
        }

        CommissionRule::query()->updateOrCreate(
            ['scope_type' => 'global', 'scope_id' => null, 'effective_from' => $effectiveFrom],
            [
                'rate_bps' => 1500,
                'fixed_minor' => 0,
                'cap_minor' => null,
                'currency' => 'INR',
                'effective_to' => null,
                'is_active' => true,
            ],
        );

        TaxRule::query()->updateOrCreate(
            ['scope_type' => 'global', 'scope_id' => null, 'tax_code' => 'GST', 'effective_from' => $effectiveFrom],
            [
                'rate_bps' => 1800,
                'effective_to' => null,
                'is_active' => true,
            ],
        );
    }
}
