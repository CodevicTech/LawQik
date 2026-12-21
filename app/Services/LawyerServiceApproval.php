<?php

namespace App\Services;

use App\Models\ServiceFee;

class LawyerServiceApproval
{
    public function resolve(string $key): ?array
    {
        foreach (app(CatalogService::class)->documentTypes() as $type) {
            if ($key === CatalogService::documentPreference($type['name'], (int) $type['subcategory_id'])) {
                return ['title' => $type['name'], 'area' => (int) $type['subcategory_id'], 'fee' => null];
            }
        }

        if (! \Illuminate\Support\Str::isUlid($key)) {
            return null;
        }

        $fee = ServiceFee::query()->customCatalogue()->where('public_id', $key)->first();

        return $fee ? ['title' => $fee->title, 'area' => (int) $fee->subcategory_id, 'fee' => $fee->id] : null;
    }
}
