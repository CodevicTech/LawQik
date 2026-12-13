<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ServiceFee;
use App\Models\User;
use Illuminate\Support\Collection;

class ServiceFeeService
{
    public function activeFee(
        string $serviceType,
        ?int $categoryId = null,
        ?int $subcategoryId = null,
    ): ?ServiceFee {
        $now = now();

        $query = ServiceFee::query()
            ->where('service_type', $serviceType)
            ->where('is_active', true)
            ->where(fn ($builder) => $builder
                ->whereNull('effective_from')
                ->orWhere('effective_from', '<=', $now))
            ->where(fn ($builder) => $builder
                ->whereNull('effective_to')
                ->orWhere('effective_to', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($subcategoryId !== null) {
            $fee = (clone $query)->where('subcategory_id', $subcategoryId)->first();

            if ($fee !== null) {
                return $fee;
            }
        }

        if ($categoryId !== null) {
            $fee = (clone $query)
                ->whereNull('subcategory_id')
                ->where('category_id', $categoryId)
                ->first();

            if ($fee !== null) {
                return $fee;
            }
        }

        return (clone $query)
            ->whereNull('category_id')
            ->whereNull('subcategory_id')
            ->first();
    }

    /**
     * @return array{
     *     service_fee_id: int,
     *     base_minor: int,
     *     tax_minor: int,
     *     total_minor: int,
     *     platform_commission_minor: int,
     *     lawyer_payout_minor: int,
     *     currency: string,
     *     followup_limit: int,
     *     response_deadline_hours: int,
     *     delivery_deadline_hours: int,
     *     price_snapshot: array<string, mixed>
     * }
     */
    public function quote(
        string $serviceType,
        ?int $categoryId = null,
        ?int $subcategoryId = null,
    ): array {
        $fee = $this->activeFee($serviceType, $categoryId, $subcategoryId);

        if ($fee === null) {
            throw ApiException::notFound(
                'No price is configured for this service yet.',
                'SERVICE_FEE_NOT_CONFIGURED',
            );
        }

        return [
            'service_fee_id' => $fee->id,
            'public_id' => $fee->public_id,
            'title' => $fee->title,
            'description' => $fee->description,
            'service_type' => $fee->service_type,
            'base_minor' => $fee->amount_minor,
            'tax_minor' => $fee->tax_minor,
            'total_minor' => $fee->total_minor,
            'platform_commission_minor' => $fee->platform_commission_minor,
            'lawyer_payout_minor' => $fee->lawyer_payout_minor,
            'currency' => $fee->currency,
            'followup_limit' => $fee->followup_limit,
            'response_deadline_hours' => $fee->response_deadline_hours,
            'delivery_deadline_hours' => $fee->delivery_deadline_hours,
            'price_snapshot' => [
                'service_fee_public_id' => $fee->public_id,
                'title' => $fee->title,
                'base_minor' => $fee->amount_minor,
                'tax_minor' => $fee->tax_minor,
                'total_minor' => $fee->total_minor,
                'commission_minor' => $fee->platform_commission_minor,
                'lawyer_payout_minor' => $fee->lawyer_payout_minor,
                'currency' => $fee->currency,
                'followup_limit' => $fee->followup_limit,
                'response_deadline_hours' => $fee->response_deadline_hours,
                'delivery_deadline_hours' => $fee->delivery_deadline_hours,
            ],
        ];
    }

    /**
     * @return Collection<int, ServiceFee>
     */
    public function activeFees(string $serviceType = 'written_advice'): Collection
    {
        $now = now();

        return ServiceFee::query()
            ->where('service_type', $serviceType)
            ->where('is_active', true)
            ->where(fn ($builder) => $builder
                ->whereNull('effective_from')
                ->orWhere('effective_from', '<=', $now))
            ->where(fn ($builder) => $builder
                ->whereNull('effective_to')
                ->orWhere('effective_to', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function quoteForUser(User $customer, string $serviceType, ?int $categoryId, ?int $subcategoryId): array
    {
        return $this->quote($serviceType, $categoryId, $subcategoryId);
    }
}
