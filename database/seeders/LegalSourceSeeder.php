<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LegalSource;
use Illuminate\Database\Seeder;

/**
 * Curated reference links only. No section numbers or case names are stored,
 * so the assistant cannot present them as verified citations.
 */
class LegalSourceSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            [
                'title' => 'India Code — statutory database',
                'url' => 'https://www.indiacode.nic.in/',
                'description' => 'Official database of central and state legislation. Verify the current text of any provision here.',
                'language' => 'en',
                'sort_order' => 1,
            ],
            [
                'title' => 'Legislative Department, Ministry of Law and Justice',
                'url' => 'https://legislative.gov.in/',
                'description' => 'Official source for Acts, ordinances and legislative materials.',
                'language' => 'en',
                'sort_order' => 2,
            ],
            [
                'title' => 'Supreme Court of India',
                'url' => 'https://www.sci.gov.in/',
                'description' => 'Official judgments and court information. Confirm any case citation with the court record.',
                'language' => 'en',
                'sort_order' => 3,
            ],
            [
                'title' => 'National Legal Services Authority',
                'url' => 'https://nalsa.gov.in/',
                'description' => 'Official information on legal aid, mediation and consumer legal services.',
                'language' => 'en',
                'sort_order' => 4,
            ],
            [
                'title' => 'Bar Council of India',
                'url' => 'https://barcouncilofindia.org/',
                'description' => 'Official advocate registration and professional-conduct information.',
                'language' => 'en',
                'sort_order' => 5,
            ],
            [
                'title' => 'Indian Kanoon',
                'url' => 'https://indiankanoon.org/',
                'description' => 'Case-law search aggregator. Cross-check every judgment against an official court record.',
                'language' => 'en',
                'sort_order' => 6,
            ],
        ];

        foreach ($sources as $source) {
            LegalSource::query()->updateOrCreate(
                ['url' => $source['url']],
                $source + ['is_active' => true, 'citation' => null],
            );
        }
    }
}
