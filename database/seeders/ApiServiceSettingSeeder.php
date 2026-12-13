<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ApiServiceSetting;
use App\Services\ApiServiceSettingsService;
use Illuminate\Database\Seeder;

class ApiServiceSettingSeeder extends Seeder
{
    public function run(): void
    {
        /** @var ApiServiceSettingsService $service */
        $service = app(ApiServiceSettingsService::class);

        foreach ($service->definitions() as $key => $definition) {
            ApiServiceSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'is_secret' => (bool) $definition['secret'],
                    'is_public' => false,
                ],
            );
        }
    }
}
