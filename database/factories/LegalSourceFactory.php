<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LegalSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LegalSource>
 */
class LegalSourceFactory extends Factory
{
    protected $model = LegalSource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'url' => 'https://example.test/'.fake()->unique()->slug(),
            'description' => null,
            'language' => 'en',
            'citation' => null,
            'is_active' => true,
            'sort_order' => 1,
        ];
    }
}
