<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\AdminService;
use Illuminate\Database\Seeder;

class DemoLawyerSeeder extends Seeder
{
    public function run(AdminService $admin): void
    {
        $created = $admin->addDemoLawyers();

        $this->command?->info("$created disabled demo lawyer profiles added.");
    }
}
