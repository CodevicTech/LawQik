<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ExpertiseSubcategory;
use App\Models\ServiceFee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BusinessServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            '01K0000000B000000000000001' => ['Company Registration', 'company-formation', 'Get help choosing a company structure and preparing your registration documents.', 'Proposed company and business activity'],
            '01K0000000B000000000000002' => ['GST Registration', 'gst', 'Get help preparing your business details and documents for GST registration.', 'Business activity and state'],
            '01K0000000B000000000000003' => ['GST Filing', 'gst', 'Get help reviewing your records and preparing a GST return.', 'Return period and filing questions'],
            '01K0000000B000000000000004' => ['Food Licence', 'compliance', 'Get help identifying the licence and documents for your food business.', 'Food business type and location'],
            '01K0000000B000000000000005' => ['Trademark Registration', 'trademark', 'Get help preparing a trademark application for your brand name or logo.', 'Brand name and goods or services'],
            '01K0000000B000000000000006' => ['Udyam Registration Certificate', 'compliance', 'Get help with Udyam registration and obtaining your MSME certificate.', 'Business activity and current registration status'],
        ];
        $areas = ExpertiseSubcategory::query()->whereIn('slug', array_column($services, 1))->get()->keyBy('slug');

        DB::transaction(function () use ($services, $areas): void {
            $position = 0;
            foreach ($services as $publicId => [$title, $slug, $description, $field]) {
                $area = $areas->get($slug);
                ServiceFee::query()->firstOrCreate(['public_id' => $publicId], [
                    'service_type' => ServiceFee::CUSTOM,
                    'category_id' => $area->category_id,
                    'subcategory_id' => $area->id,
                    'title' => $title,
                    'description' => $description.' The listed fee covers assistance. Government fees are separate.',
                    'amount_minor' => 99900,
                    'tax_minor' => 0,
                    'total_minor' => 99900,
                    'platform_commission_minor' => 0,
                    'lawyer_payout_minor' => 99900,
                    'currency' => 'INR',
                    'sort_order' => $position++,
                    'is_active' => true,
                    'metadata' => [
                        'allow_upload' => true,
                        'featured_business' => true,
                        'fields' => [['label' => $field, 'kind' => 'description', 'required' => true]],
                    ],
                ]);
            }
        });
    }
}
