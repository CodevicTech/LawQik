<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CommissionRule;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\PriceQuote;
use App\Models\PriceRule;
use App\Models\ServiceFee;
use App\Models\TaxRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PricingService
{
    public function __construct(private readonly PricingFloorService $pricingFloorService) {}

    /**
     * @return array<string, mixed>
     */
    public function quote(User $user, string $typeCode, int $subcategoryId, ?int $durationMinutes = null, ?int $lawyerProfileId = null, bool $instant = false, ?array $documentReview = null, ?ServiceFee $customService = null, bool $freeChat = false): PriceQuote
    {
        $type = ConsultationType::query()->where('code', $typeCode)->where('is_active', true)->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->findOrFail($subcategoryId);
        $duration = $durationMinutes ?: (int) $type->initial_minutes;

        if (! ConsultationPackage::isAllowedDuration($duration)) {
            throw ApiException::validation(
                'Consultations are only available in 15, 30 or 45 minute sessions.',
                ['duration_minutes' => ['The duration must be 15, 30 or 45 minutes.']],
            );
        }

        $units = 1;
        $instantFee = $package = $priceRule = null;
        if ($freeChat) {
            $baseMinor = 0;
            $currency = 'INR';
        } elseif ($customService !== null) {
            $baseMinor = $customService->amount_minor;
            $currency = $customService->currency;
        } elseif ($documentReview !== null) {
            $baseMinor = $documentReview['price_minor'];
            $currency = 'INR';
        } else {
            $lawyerProfileId ??= $user->lawyerProfile?->id;
            $package = ConsultationPackage::query()
                ->active()
                ->where('consultation_type_id', $type->id)
                ->where('duration_minutes', $duration)
                ->first();
            $instantFee = $instant ? ($package?->metadata['instant_fee_minor'] ?? null) : null;
            $priceRule = $instantFee !== null ? null : $this->activeRule(
                PriceRule::query()->when(
                    ($package?->metadata['admin_base_price'] ?? false) === true,
                    fn (Builder $query) => $query->where('scope_type', 'lawyer'),
                ),
                $type->id,
                $subcategory->id,
                $duration,
                $lawyerProfileId,
            );

            if ($priceRule !== null) {
                $package = null;
                $units = (int) ceil($duration / $priceRule->duration_minutes);
                $baseMinor = $priceRule->amount_minor * $units;
                $currency = (string) $priceRule->currency;
            } else {
                if ($package !== null) {
                    $baseMinor = (int) ($instantFee ?? $package->price_minor);
                    $currency = (string) $package->currency;
                } else {
                    $priceRule = $this->activeRule(
                        PriceRule::query(),
                        $type->id,
                        $subcategory->id,
                        (int) $type->default_duration_minutes,
                        $lawyerProfileId,
                    );

                    if ($priceRule === null) {
                        throw ApiException::unavailable('No active price rule is configured.', 'PRICE_RULE_MISSING');
                    }

                    $units = (int) ceil($duration / $priceRule->duration_minutes);
                    $baseMinor = $priceRule->amount_minor * $units;
                    $currency = (string) $priceRule->currency;
                }
            }

            if ($type->code === 'chat') {
                $this->pricingFloorService->assertAtLeast($baseMinor, 'base_minor');
            }
        }

        $taxRule = TaxRule::query()
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->where(function ($query) use ($subcategory) {
                $query->where('scope_type', 'global')
                    ->orWhere(fn ($q) => $q->where('scope_type', 'category')->where('scope_id', $subcategory->category_id))
                    ->orWhere(fn ($q) => $q->where('scope_type', 'subcategory')->where('scope_id', $subcategory->id));
            })
            ->orderByRaw("CASE scope_type WHEN 'subcategory' THEN 0 WHEN 'category' THEN 1 ELSE 2 END")
            ->first();

        if ($documentReview !== null && $taxRule !== null) {
            $baseMinor = (int) round($baseMinor * 10000 / (10000 + $taxRule->rate_bps));
        }
        $taxMinor = $documentReview !== null
            ? $documentReview['price_minor'] - $baseMinor
            : ($taxRule ? (int) round($baseMinor * $taxRule->rate_bps / 10000) : 0);

        $commissionRule = $this->activeRule(
            CommissionRule::query(),
            null,
            $subcategory->id,
            null,
            $lawyerProfileId,
        );

        $commissionMinor = 0;
        if ($commissionRule !== null) {
            $commissionMinor = $commissionRule->fixed_minor + (int) round($baseMinor * $commissionRule->rate_bps / 10000);
            if ($commissionRule->cap_minor !== null) {
                $commissionMinor = min($commissionMinor, $commissionRule->cap_minor);
            }
        }

        if ($documentReview !== null) {
            $commissionMinor = $documentReview['margin_bps'] === null
                ? min($baseMinor, $commissionMinor)
                : (int) round($baseMinor * $documentReview['margin_bps'] / 10000);
        }

        $snapshot = [
            'consultation_type' => ['id' => $type->id, 'code' => $type->code, 'billing_mode' => $type->billing_mode],
            'subcategory' => ['id' => $subcategory->id, 'category_id' => $subcategory->category_id],
            'price_rule' => $priceRule?->only(['id', 'scope_type', 'scope_id', 'amount_minor', 'duration_minutes', 'currency']),
            'package' => $package?->only(['id', 'public_id', 'duration_minutes', 'price_minor', 'currency', 'followup_limit', 'includes_written_summary']),
            'tax_rule' => $taxRule?->only(['id', 'tax_code', 'rate_bps']),
            'commission_rule' => $commissionRule?->only(['id', 'rate_bps', 'fixed_minor', 'cap_minor']),
            'commission_minor' => $commissionMinor,
            'duration_units' => $units,
        ];

        if ($documentReview !== null) {
            $snapshot['document_review'] = $documentReview;
        }
        if ($customService !== null) {
            $taxMinor = $customService->tax_minor;
            $snapshot['commission_minor'] = $customService->platform_commission_minor;
            $snapshot['custom_service'] = $customService->catalogueEntry();
        }
        if ($commissionRule?->scope_type === 'lawyer') {
            $snapshot['commission_minor'] = min($baseMinor, $commissionRule->fixed_minor + (int) round($baseMinor * $commissionRule->rate_bps / 10000), $commissionRule->cap_minor ?? $baseMinor);
        }
        if ($freeChat) {
            $snapshot['commission_minor'] = 0;
            $snapshot['free_chat'] = true;
        }

        if ($instantFee !== null) {
            $snapshot['package']['instant_fee_minor'] = $baseMinor;
            $snapshot['package']['price_minor'] = $baseMinor;
        }

        return DB::transaction(fn (): PriceQuote => PriceQuote::query()->create([
            'customer_id' => $user->id,
            'consultation_type_id' => $type->id,
            'subcategory_id' => $subcategory->id,
            'duration_minutes' => $duration,
            'base_minor' => $baseMinor,
            'tax_minor' => $taxMinor,
            'total_minor' => $baseMinor + $taxMinor,
            'currency' => $currency,
            'price_snapshot' => $snapshot,
            'expires_at' => now()->addMinutes(15),
        ]));
    }

    /**
     * @param  Builder<PriceRule|CommissionRule>  $query
     */
    private function activeRule(
        $query,
        ?int $typeId,
        int $subcategoryId,
        ?int $fallbackDuration,
        ?int $lawyerProfileId = null,
    ): ?Model {
        $subcategory = ExpertiseSubcategory::query()->find($subcategoryId);

        return $query
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->when($typeId !== null, fn ($q) => $q->where('consultation_type_id', $typeId))
            ->when($fallbackDuration !== null, fn ($q) => $q->where('duration_minutes', $fallbackDuration))
            ->where(function ($query) use ($subcategory, $lawyerProfileId): void {
                $query->where('scope_type', 'global')
                    ->orWhere(fn ($q) => $q->where('scope_type', 'category')->where('scope_id', $subcategory?->category_id))
                    ->orWhere(fn ($q) => $q->where('scope_type', 'subcategory')->where('scope_id', $subcategory?->id));

                if ($lawyerProfileId !== null) {
                    $query->orWhere(fn ($q) => $q->where('scope_type', 'lawyer')->where('scope_id', $lawyerProfileId));
                }
            })
            ->orderByRaw("CASE scope_type WHEN 'lawyer' THEN 0 WHEN 'subcategory' THEN 1 WHEN 'category' THEN 2 ELSE 3 END")
            ->first();
    }
}
