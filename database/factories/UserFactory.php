<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_type' => 'customer',
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone_e164' => null,
            'password' => 'password',
            'email_verified_at' => now(),
            'phone_verified_at' => null,
            'status' => 'active',
            'preferred_language' => 'en',
            'timezone' => 'UTC',
        ];
    }

    public function customer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'account_type' => 'customer',
        ]);
    }

    public function lawyer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'account_type' => 'lawyer',
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes): array => [
            'account_type' => 'staff',
        ]);
    }
}
