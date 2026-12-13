<?php

namespace Database\Factories;

use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrder>
 */
class ServiceOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = 99900;
        $tax = 0;

        return [
            'customer_id' => User::factory(),
            'service_type' => 'written_advice',
            'status' => ServiceOrder::STATUS_PENDING_PAYMENT,
            'amount_minor' => $amount,
            'tax_minor' => $tax,
            'discount_minor' => 0,
            'total_minor' => $amount + $tax,
            'platform_commission_minor' => 19900,
            'lawyer_payout_minor' => 80000,
            'currency' => 'INR',
            'price_snapshot' => [],
            'metadata' => [],
            'expires_at' => now()->addDay(),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => ServiceOrder::STATUS_PAID,
            'paid_at' => now(),
        ]);
    }
}
