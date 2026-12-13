<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AiCreditPackage;
use Illuminate\Database\Seeder;

class AiCreditPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            ['code' => 'STARTER10', 'name' => 'Starter · 10 questions', 'credits' => 10, 'price_minor' => 49900, 'sort_order' => 1],
            ['code' => 'STANDARD50', 'name' => 'Standard · 50 questions', 'credits' => 50, 'price_minor' => 199900, 'sort_order' => 2],
            ['code' => 'PRO150', 'name' => 'Pro · 150 questions', 'credits' => 150, 'price_minor' => 499900, 'sort_order' => 3],
        ];

        foreach ($packages as $package) {
            AiCreditPackage::query()->updateOrCreate(
                ['code' => $package['code']],
                $package + ['currency' => 'INR', 'is_active' => true, 'metadata' => []],
            );
        }
    }
}
