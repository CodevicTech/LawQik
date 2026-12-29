<?php

declare(strict_types=1);

use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use Database\Seeders\BusinessServiceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $chat = ConsultationType::query()->where('code', 'chat')->value('id');
        if ($chat) {
            foreach ([15 => [49900, 29900], 30 => [99800, 54900], 45 => [149700, 74900]] as $minutes => [$old, $new]) {
                DB::table('consultation_packages')->where('consultation_type_id', $chat)
                    ->where('duration_minutes', $minutes)->where('currency', 'INR')
                    ->where('price_minor', $old)->whereNull('metadata->admin_base_price')
                    ->update(['price_minor' => $new]);
            }
            DB::table('price_rules')->where('consultation_type_id', $chat)
                ->where('scope_type', 'global')->whereNull('scope_id')->where('duration_minutes', 15)
                ->where('effective_from', '2020-01-01 00:00:00+00')->where('currency', 'INR')
                ->where('amount_minor', 49900)->update(['amount_minor' => 29900]);
        }

        if (! ExpertiseSubcategory::query()->exists()) {
            return;
        }
        (new BusinessServiceSeeder)->run();
        foreach ([
            1 => ['Company Registration', 'Company Registration Consultation'],
            4 => ['Food Licence', 'FSSAI Basic Registration'],
            6 => ['Udyam Registration Certificate', 'Udyam Document Review'],
        ] as $id => [$original, $title]) {
            DB::table('service_fees')->where('public_id', '01K0000000B00000000000000'.$id)
                ->where('title', $original)->update(['title' => $title]);
        }
        // Only replace the original descriptions. Keep custom copy and existing order snapshots.
        foreach ([
            1 => ['Get help choosing a company structure and preparing your registration documents.', 'Compare business structures and get a registration checklist. Incorporation is a separate service.'],
            3 => ['Get help reviewing your records and preparing a GST return.', 'Review records and prepare GSTR-1 and GSTR-3B for one GSTIN and one month.'],
            4 => ['Get help identifying the licence and documents for your food business.', 'Prepare a basic FSSAI food registration application for one premises.'],
            5 => ['Get help preparing a trademark application for your brand name or logo.', 'Prepare a trademark application for one mark in one class.'],
            6 => ['Get help with Udyam registration and obtaining your MSME certificate.', 'Review your MSME details before you apply yourself. Udyam registration is free on the government portal.'],
        ] as $id => [$old, $new]) {
            DB::table('service_fees')->where('public_id', '01K0000000B00000000000000'.$id)
                ->where('description', $old.' The listed fee covers assistance. Government fees are separate.')
                ->update(['description' => $new.' Government fees, if any, are separate.']);
        }
        foreach ([2 => 79900, 3 => 79900, 4 => 149900, 5 => 199900, 6 => 49900] as $id => $fee) {
            DB::table('service_fees')->where('public_id', '01K0000000B00000000000000'.$id)
                ->where('currency', 'INR')->where('amount_minor', 99900)->where('total_minor', 99900)
                ->where('tax_minor', 0)->where('platform_commission_minor', 0)->where('lawyer_payout_minor', 99900)
                ->update(['amount_minor' => $fee, 'total_minor' => $fee, 'lawyer_payout_minor' => $fee]);
        }
    }

    public function down(): void
    {
        // Keep order references and subsequent admin pricing changes intact.
    }
};
