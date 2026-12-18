<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\State;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;

class CatalogService
{
    public static function documentPreference(string $name, int $subcategoryId): string
    {
        return 'document:'.hash('sha256', $subcategoryId.'|'.$name);
    }

    public function documentReviewPricing(): array
    {
        return SystemSetting::query()->find('app.client.document_review_pricing')?->value ?? [
            ['price_minor' => 39900, 'margin_bps' => null],
            ['price_minor' => 69900, 'margin_bps' => null],
            ['price_minor' => 99900, 'margin_bps' => null],
        ];
    }

    public function documentExpertise(): Collection
    {
        return ExpertiseSubcategory::query()->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'slug'])->keyBy('id');
    }

    public function documentTypes(bool $includeUnavailable = false): array
    {
        $expertise = $this->documentExpertise();
        $types = SystemSetting::query()->find('app.client.document_types')?->value;
        if ($types === null) {
            $defaults = [
                'Court Order Explanations' => 'civil-litigation',
                'Case Drafting' => 'civil-litigation',
                'RTI Drafting' => 'civil-litigation',
                'Other Document Draft' => 'civil-litigation',
                'Legal Document Clarification' => 'civil-litigation',
                'Property Title Review' => 'land-title',
                'Sale Deed Review' => 'sale-deed',
                'Rental Agreement' => 'tenancy-dispute',
                'Contract Review' => 'contract-dispute',
                'Agreement Review' => 'contract-dispute',
                'Legal Notice' => 'civil-litigation',
                'Traffic Challan Review' => 'motor-accident-claims',
                'Partition deed' => 'property-dispute',
                'Power of attorney' => 'civil-litigation',
            ];
            $types = [];
            foreach ($defaults as $name => $slug) {
                $id = $expertise->firstWhere('slug', $slug)?->id;
                if ($id !== null) {
                    $types[] = ['name' => $name, 'subcategory_id' => $id];
                }
            }
        }

        if ($includeUnavailable) {
            return $types;
        }

        return array_values(array_filter($types, fn ($type) => $expertise->has($type['subcategory_id'])));
    }

    public function categories(?string $search = null)
    {
        return ExpertiseCategory::query()
            ->with(['subcategories' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')])
            ->when($search, fn ($query) => $query->where('name', 'ilike', "%{$search}%"))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    public function subcategories(int $categoryId)
    {
        return ExpertiseSubcategory::query()
            ->where('category_id', $categoryId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    public function countries()
    {
        return Country::query()->where('is_active', true)->orderBy('name')->get();
    }

    public function states(?int $countryId = null)
    {
        return State::query()
            ->when($countryId, fn ($query) => $query->where('country_id', $countryId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function cities(?int $stateId = null, ?string $search = null)
    {
        return City::query()
            ->with(['district', 'state'])
            ->when($stateId, fn ($query) => $query->where('state_id', $stateId))
            ->when($search, fn ($query) => $query->where('name', 'ilike', "%{$search}%"))
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(100)
            ->get();
    }
}
