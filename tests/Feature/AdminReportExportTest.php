<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\Payment;
use Illuminate\Support\Str;

class AdminReportExportTest extends AdminTestCase
{
    public function test_admin_can_view_report_summary_for_a_date_range(): void
    {
        $admin = $this->adminUser();
        $this->makeConsultationWithPayment();

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Reports & exports')
            ->assertSee('Captured revenue')
            ->assertSee('Service orders')
            ->assertSee('Document analysis')
            ->assertSee('AI questions')
            ->assertSee('CSV exports');
    }

    public function test_admin_can_export_each_dataset_as_csv(): void
    {
        $admin = $this->adminUser();
        $this->makeConsultationWithPayment();

        foreach ([
            'consultations',
            'payments',
            'users',
            'audit',
            'service_orders',
            'written_advice',
            'document_analysis',
            'drafting',
            'ai_usage',
            'credit_transactions',
            'coupon_redemptions',
        ] as $dataset) {
            $response = $this->actingAs($admin)
                ->get(route('admin.reports.export', ['dataset' => $dataset]));

            $response->assertOk();
            $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
            $this->assertStringContainsString($dataset.'-', (string) $response->headers->get('content-disposition'));
        }
    }

    public function test_unknown_export_dataset_returns_not_found(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('admin.reports.export', ['dataset' => 'unknown']))
            ->assertNotFound();
    }

    private function makeConsultationWithPayment(): Consultation
    {
        $customer = $this->userWithRoles(['customer'], ['email' => 'report-customer@example.test']);
        $lawyerUser = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'report-lawyer@example.test',
        ]);
        $lawyer = $this->lawyerProfile($lawyerUser, ['display_name' => 'Report Counsel']);
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->where('category_id', $category->id)->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => 'completed',
            'expected_duration_minutes' => 30,
            'price_snapshot' => ['base_minor' => 100000],
            'total_minor' => 100000,
            'platform_commission_minor' => 15000,
            'lawyer_payout_minor' => 85000,
            'currency' => 'INR',
            'scheduled_at' => now()->subDay(),
        ]);

        Payment::query()->create([
            'public_id' => (string) Str::ulid(),
            'consultation_id' => $consultation->id,
            'customer_id' => $customer->id,
            'amount_minor' => 100000,
            'tax_minor' => 0,
            'total_minor' => 100000,
            'currency' => 'INR',
            'provider' => 'manual',
            'method' => 'card',
            'status' => 'captured',
            'captured_at' => now(),
        ]);

        return $consultation;
    }
}
