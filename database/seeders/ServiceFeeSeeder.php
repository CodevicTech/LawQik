<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ServiceFee;
use Illuminate\Database\Seeder;

class ServiceFeeSeeder extends Seeder
{
    public function run(): void
    {
        $fees = [
            [
                'service_type' => 'written_advice',
                'title' => 'Written legal advice',
                'description' => 'A written opinion from an advocate with follow-up clarifications.',
                'amount_minor' => 99900,
                'platform_commission_minor' => 19900,
                'lawyer_payout_minor' => 80000,
                'delivery_deadline_hours' => 72,
            ],
            [
                'service_type' => 'document_analysis',
                'title' => 'AI document analysis',
                'description' => 'Structured AI analysis of an uploaded legal document; not a substitute for advocate advice.',
                'amount_minor' => 39900,
                'platform_commission_minor' => 0,
                'lawyer_payout_minor' => 0,
                'delivery_deadline_hours' => 24,
            ],
            [
                'service_type' => 'document_analysis_review',
                'title' => 'Document analysis with advocate review',
                'description' => 'Structured AI analysis followed by an advocate-reviewed summary.',
                'amount_minor' => 99900,
                'platform_commission_minor' => 19900,
                'lawyer_payout_minor' => 80000,
                'delivery_deadline_hours' => 48,
            ],
            [
                'service_type' => 'drafting',
                'title' => 'Legal drafting with advocate approval',
                'description' => 'Draft prepared with AI assistance and approved by an advocate before delivery.',
                'amount_minor' => 149900,
                'platform_commission_minor' => 29900,
                'lawyer_payout_minor' => 120000,
                'delivery_deadline_hours' => 72,
            ],
        ];

        foreach ($fees as $fee) {
            ServiceFee::query()->updateOrCreate(
                [
                    'service_type' => $fee['service_type'],
                    'category_id' => null,
                    'subcategory_id' => null,
                ],
                $fee + [
                    'tax_minor' => 0,
                    'total_minor' => (int) $fee['amount_minor'],
                    'currency' => 'INR',
                    'followup_limit' => 2,
                    'response_deadline_hours' => 24,
                    'sort_order' => 0,
                    'is_active' => true,
                ],
            );
        }
    }
}
