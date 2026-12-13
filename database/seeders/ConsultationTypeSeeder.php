<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ConsultationType;
use Illuminate\Database\Seeder;

class ConsultationTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'chat', 'name' => 'Chat', 'default_duration_minutes' => 15, 'billing_mode' => 'fixed_block', 'initial_minutes' => 15, 'increment_minutes' => 15, 'grace_minutes' => 2, 'sort_order' => 1],
            ['code' => 'voice', 'name' => 'Voice call', 'default_duration_minutes' => 15, 'billing_mode' => 'fixed_block', 'initial_minutes' => 15, 'increment_minutes' => 15, 'grace_minutes' => 2, 'sort_order' => 2],
            ['code' => 'video', 'name' => 'Video call', 'default_duration_minutes' => 15, 'billing_mode' => 'fixed_block', 'initial_minutes' => 15, 'increment_minutes' => 15, 'grace_minutes' => 2, 'sort_order' => 3],
        ];

        foreach ($types as $type) {
            ConsultationType::query()->updateOrCreate(['code' => $type['code']], $type + ['is_active' => true, 'metadata' => []]);
        }
    }
}
