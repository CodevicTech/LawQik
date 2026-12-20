<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $seeders = [
            RbacSeeder::class,
            LocationSeeder::class,
            ExpertiseSeeder::class,
            ConsultationTypeSeeder::class,
            PricingSeeder::class,
            ConsultationPackageSeeder::class,
            AiCreditPackageSeeder::class,
            LegalSourceSeeder::class,
            ServiceFeeSeeder::class,
            BusinessServiceSeeder::class,
            LedgerAccountSeeder::class,
            SystemSettingSeeder::class,
            ApiServiceSettingSeeder::class,
        ];

        if (app()->environment('local')) {
            $seeders[] = DemoDataSeeder::class;
            $seeders[] = AppCarouselDemoSeeder::class;
        }

        $this->call($seeders);
    }
}
