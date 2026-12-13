<?php

namespace Database\Factories;

use App\Models\ServiceFee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceFee>
 */
class ServiceFeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = 99900;

        return [
            'service_type' => 'written_advice',
            'title' => 'Written legal advice',
            'description' => 'A written opinion from an advocate.',
            'amount_minor' => $amount,
            'tax_minor' => 0,
            'total_minor' => $amount,
            'platform_commission_minor' => 19900,
            'lawyer_payout_minor' => 80000,
            'currency' => 'INR',
            'followup_limit' => 2,
            'response_deadline_hours' => 24,
            'delivery_deadline_hours' => 72,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
