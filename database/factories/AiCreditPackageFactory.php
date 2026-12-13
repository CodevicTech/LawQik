<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiCreditPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCreditPackage>
 */
class AiCreditPackageFactory extends Factory
{
    protected $model = AiCreditPackage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'AI'.strtoupper(fake()->unique()->bothify('####??')),
            'name' => fake()->words(3, true).' credits',
            'description' => null,
            'credits' => 10,
            'price_minor' => 49900,
            'currency' => 'INR',
            'validity_days' => null,
            'sort_order' => 1,
            'is_active' => true,
            'metadata' => [],
        ];
    }
}
