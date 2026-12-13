<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PromotionalOffer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromotionalOffer>
 */
class PromotionalOfferFactory extends Factory
{
    protected $model = PromotionalOffer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'SAVE'.strtoupper(fake()->unique()->bothify('####??')),
            'title' => fake()->words(3, true),
            'description' => null,
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'max_discount_minor' => null,
            'min_order_minor' => 0,
            'usage_limit' => 100,
            'per_user_limit' => 1,
            'used_count' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
            'applies_to_service' => 'all',
            'category_id' => null,
            'first_purchase_only' => false,
            'minimum_quantity' => 1,
            'combinable' => false,
            'campaign_budget_minor' => null,
            'customer_group' => 'all',
            'metadata' => [],
        ];
    }

    public function percent(int $value, ?int $maxDiscountMinor = null): static
    {
        return $this->state(fn (): array => [
            'discount_type' => 'percent',
            'discount_value' => $value,
            'max_discount_minor' => $maxDiscountMinor,
        ]);
    }

    public function fixed(int $value): static
    {
        return $this->state(fn (): array => [
            'discount_type' => 'fixed',
            'discount_value' => $value,
        ]);
    }

    public function forService(string $service): static
    {
        return $this->state(fn (): array => ['applies_to_service' => $service]);
    }
}
