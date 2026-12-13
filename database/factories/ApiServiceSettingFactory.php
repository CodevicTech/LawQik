<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiServiceSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApiServiceSetting>
 */
class ApiServiceSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'api.'.fake()->unique()->slug(2),
            'group' => 'other',
            'label' => fake()->words(2, true),
            'value' => [],
            'is_secret' => false,
            'is_public' => false,
        ];
    }
}
