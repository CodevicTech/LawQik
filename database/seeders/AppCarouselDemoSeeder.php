<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\HomepageBanner;
use Illuminate\Database\Seeder;

class AppCarouselDemoSeeder extends Seeder
{
    public function run(): void
    {
        HomepageBanner::query()->firstOrCreate(
            ['placement' => 'home', 'title' => 'Legal help, instantly'],
            ['image_url' => '/demo/banners/legal-help-instantly.png', 'is_active' => true, 'sort_order' => 0],
        );

        foreach ([
            ['Review consultation requests', 'Check new requests and upcoming appointments.', 'consult-advocate.png'],
            ['Document support orders', 'Open Orders to review client documents.', 'ai-lawyer.png'],
        ] as $index => [$title, $subtitle, $image]) {
            HomepageBanner::query()->firstOrCreate(
                ['placement' => 'lawyer_home', 'title' => $title],
                [
                    'subtitle' => $subtitle,
                    'image_url' => '/demo/banners/'.$image,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}
