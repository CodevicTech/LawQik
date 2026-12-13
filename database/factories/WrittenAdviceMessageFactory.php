<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WrittenAdviceMessage;
use App\Models\WrittenAdviceOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WrittenAdviceMessage>
 */
class WrittenAdviceMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'written_advice_order_id' => WrittenAdviceOrder::factory(),
            'sender_id' => User::factory(),
            'sender_role' => 'customer',
            'kind' => 'question',
            'body' => fake()->sentence(),
            'is_read' => false,
        ];
    }
}
