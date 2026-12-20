<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ExpertiseSubcategory;
use App\Models\ServiceFee;
use Illuminate\Database\Seeder;

class DocumentDraftingServiceSeeder extends Seeder
{
    public function run(): void
    {
        $drafts = [
            ['01K0000000D000000000000001', 'RTI Application Draft', 'civil-litigation', 99900],
            ['01K0000000D000000000000002', 'High Court Case Draft', 'civil-litigation', 299900],
            ['01K0000000D000000000000003', 'District Court Case Draft', 'civil-litigation', 190000],
            ['01K0000000D000000000000004', 'Sale Deed Format Draft', 'sale-deed', 149900],
            ['01K0000000D000000000000005', 'Rental Agreement Draft', 'tenancy-dispute', 99900],
            ['01K0000000D000000000000006', 'Legal Notice Draft', 'contract-dispute', 129900],
        ];

        foreach ($drafts as $index => [$id, $title, $slug, $fee]) {
            $area = ExpertiseSubcategory::query()->where('slug', $slug)->first();
            if ($area === null) {
                continue;
            }
            $payout = (int) round($fee * .8);
            ServiceFee::query()->firstOrCreate(['public_id' => $id], [
                'service_type' => ServiceFee::CUSTOM,
                'category_id' => $area->category_id,
                'subcategory_id' => $area->id,
                'title' => $title,
                'description' => 'A lawyer prepares the draft based on your instructions. Filing and registration fees are separate.',
                'amount_minor' => $fee,
                'tax_minor' => 0,
                'total_minor' => $fee,
                'platform_commission_minor' => $fee - $payout,
                'lawyer_payout_minor' => $payout,
                'currency' => 'INR',
                'sort_order' => $index,
                'is_active' => true,
                'metadata' => ['document_drafting' => true, 'lawyer_percentage' => 80, 'allow_upload' => true],
            ]);
        }
    }
}
