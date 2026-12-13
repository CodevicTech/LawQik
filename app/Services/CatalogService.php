<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\State;

class CatalogService
{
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
