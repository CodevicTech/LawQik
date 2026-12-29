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
            '01K0000000B000000000000001' => ['Company Registration Consultation', 'company-formation', 99900, 'Compare business structures and get a registration checklist. Incorporation is a separate service.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000002' => ['GST Registration', 'gst', 79900, 'Prepare one GST registration application for one state.', 'State, filing period and GST request'],
            '01K0000000B000000000000003' => ['GST Filing', 'gst', 79900, 'Review records and prepare GSTR-1 and GSTR-3B for one GSTIN and one month.', 'State, filing period and GST request'],
            '01K0000000B000000000000004' => ['FSSAI Basic Registration', 'compliance', 149900, 'Prepare a basic FSSAI food registration application for one premises.', 'Business activity and location'],
            '01K0000000B000000000000005' => ['Trademark Registration', 'trademark', 199900, 'Prepare a trademark application for one mark in one class.', 'Brand name and goods or services'],
            '01K0000000B000000000000006' => ['Udyam Document Review', 'compliance', 49900, 'Review your MSME details before you apply yourself. Udyam registration is free on the government portal.', 'Business activity and location'],
            '01K0000000B000000000000007' => ['Private Limited Company Registration', 'company-formation', 449900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000008' => ['One Person Company (OPC) Registration', 'company-formation', 399900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000009' => ['Limited Liability Partnership (LLP) Registration', 'company-formation', 449900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000010' => ['Partnership Firm Registration', 'company-formation', 249900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000011' => ['Sole Proprietorship Setup', 'company-formation', 149900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000012' => ['Public Limited Company Registration', 'company-formation', 899900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000013' => ['Section 8 Company Registration', 'company-formation', 999900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000014' => ['Producer Company Registration', 'company-formation', 999900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000015' => ['Nidhi Company Registration', 'company-formation', 999900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000016' => ['Subsidiary of a Foreign Company Registration', 'company-formation', 1299900, 'Get a document checklist and help preparing formation paperwork for one business.', 'Proposed name, owners and business activity'],
            '01K0000000B000000000000017' => ['GST Amendment', 'gst', 99900, 'Prepare one change request for an existing GST registration.', 'State, filing period and GST request'],
            '01K0000000B000000000000018' => ['GST Cancellation', 'gst', 149900, 'Prepare a cancellation request for one GSTIN.', 'State, filing period and GST request'],
            '01K0000000B000000000000019' => ['Trademark Renewal', 'trademark', 249900, 'Prepare a renewal request for one trademark in one class.', 'Brand name and goods or services'],
            '01K0000000B000000000000020' => ['Trademark Objection Reply', 'trademark', 349900, 'Review one examination report and prepare a written response. Hearings are separate.', 'Brand name and goods or services'],
            '01K0000000B000000000000021' => ['FSSAI State Licence', 'compliance', 299900, 'Prepare one state food licence application for one premises.', 'Business activity and location'],
            '01K0000000B000000000000022' => ['FSSAI Central Licence', 'compliance', 449900, 'Prepare one central food licence application.', 'Business activity and location'],
            '01K0000000B000000000000023' => ['Trade Licence', 'compliance', 199900, 'Prepare a municipal trade licence application for one location.', 'Business activity and location'],
            '01K0000000B000000000000024' => ['Shops and Establishments Registration', 'compliance', 149900, 'Prepare registration documents for one establishment.', 'Business activity and location'],
            '01K0000000B000000000000025' => ['Import Export Code (IEC)', 'compliance', 149900, 'Prepare one IEC application and review supporting documents.', 'Business activity and location'],
        ];
        $areas = ExpertiseSubcategory::query()->whereIn('slug', array_column($services, 1))->get()->keyBy('slug');

        DB::transaction(function () use ($services, $areas): void {
            $position = 0;
            foreach ($services as $publicId => [$title, $slug, $fee, $description, $field]) {
                $area = $areas->get($slug);
                ServiceFee::query()->firstOrCreate(['public_id' => $publicId], [
                    'service_type' => ServiceFee::CUSTOM,
                    'category_id' => $area->category_id,
                    'subcategory_id' => $area->id,
                    'title' => $title,
                    'description' => $description.' Government fees, if any, are separate.',
                    'amount_minor' => $fee,
                    'tax_minor' => 0,
                    'total_minor' => $fee,
                    'platform_commission_minor' => 0,
                    'lawyer_payout_minor' => $fee,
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
