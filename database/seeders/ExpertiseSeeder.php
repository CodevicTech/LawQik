<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ExpertiseSeeder extends Seeder
{
    /**
     * @return array<string, array<int, string>>
     */
    private function catalog(): array
    {
        return [
            'Civil Law' => ['Contract Dispute', 'Property Dispute', 'Consumer Complaint', 'Civil Litigation'],
            'Criminal Law' => ['Bail', 'Criminal Defense', 'Cyber Crime', 'FIR Advice'],
            'Family Law' => ['Divorce', 'Child Custody', 'Maintenance', 'Marriage Registration'],
            'Corporate Law' => ['Company Formation', 'Compliance', 'Mergers & Acquisitions', 'Shareholder Dispute'],
            'Road Accident' => ['Motor Accident Claims', 'Accident Insurance Dispute'],
            'Banking and Finance' => ['Banking Dispute', 'Loan Recovery', 'Financial Regulation'],
            'Tax Law' => ['Income Tax', 'GST', 'Tax Appeal', 'International Taxation'],
            'Intellectual Property' => ['Trademark', 'Copyright', 'Patent', 'IP Licensing'],
            'Employment Law' => ['Labour Dispute', 'Employment Contract', 'Termination', 'Workplace Harassment'],
            'Real Estate' => ['Sale Deed', 'Tenancy Dispute', 'Land Title', 'RERA'],
        ];
    }

    public function run(): void
    {
        foreach ($this->catalog() as $categoryName => $subcategories) {
            $category = ExpertiseCategory::query()->updateOrCreate(
                ['slug' => Str::slug($categoryName)],
                [
                    'name' => $categoryName,
                    'description' => "Legal consultation for {$categoryName} matters.",
                    'sort_order' => 0,
                    'is_active' => true,
                ],
            );

            foreach ($subcategories as $subcategoryName) {
                ExpertiseSubcategory::query()->updateOrCreate(
                    ['category_id' => $category->id, 'slug' => Str::slug($subcategoryName)],
                    [
                        'name' => $subcategoryName,
                        'description' => "Advice on {$subcategoryName}.",
                        'sort_order' => 0,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
