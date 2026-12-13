<?php

namespace Database\Factories;

use App\Models\ServiceFee;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\WrittenAdviceOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WrittenAdviceOrder>
 */
class WrittenAdviceOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_order_id' => ServiceOrder::factory(),
            'customer_id' => User::factory(),
            'service_fee_id' => ServiceFee::factory(),
            'status' => WrittenAdviceOrder::STATUS_PENDING_PAYMENT,
            'language' => 'en',
            'subject' => 'Property boundary dispute',
            'question' => 'What are my options for a boundary dispute with my neighbour?',
            'followup_limit' => 2,
            'followups_used' => 0,
            'price_snapshot' => [
                'response_deadline_hours' => 24,
                'delivery_deadline_hours' => 72,
                'followup_limit' => 2,
            ],
            'metadata' => [],
        ];
    }

    public function awaitingLawyer(): static
    {
        return $this->state(fn (): array => [
            'status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER,
            'response_deadline_at' => now()->addDay(),
        ]);
    }
}
