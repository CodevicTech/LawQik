<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\CouponRedemption;
use App\Models\Payment;
use App\Models\PromotionalOffer;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CouponService
{
    public function assertPaidConsultation(Consultation $consultation): void
    {
        if ($consultation->status !== 'pending_payment' || $consultation->total_minor <= $consultation->tax_minor
            || data_get($consultation->metadata, 'custom_service_id') || $consultation->requiresAdminAssignment() || ! in_array($consultation->consultationType?->code, ['chat', 'voice', 'video'], true)) {
            throw $this->rejection('Choose a paid chat, audio or video consultation to use this code.');
        }
    }

    public const SERVICES = [
        'consultation',
        'written_advice',
        'document_analysis',
        'drafting',
        'ai_credits',
    ];

    /**
     * Validate a coupon against a customer, service and pre-tax amount.
     *
     * Monetary values are always integer minor units and the discount is
     * calculated on the service amount before tax so the payment totals stay
     * internally consistent (`amount + tax = total`).
     *
     * @return array{coupon: PromotionalOffer, original_minor: int, discount_minor: int, final_minor: int, currency: string}
     */
    public function validate(
        ?string $code,
        User $user,
        string $service,
        int $amountMinor,
        ?int $categoryId = null,
        int $quantity = 1,
    ): array {
        $code = trim((string) $code);

        if ($code === '') {
            throw $this->rejection('Enter a coupon code to apply a discount.');
        }

        $coupon = PromotionalOffer::query()
            ->whereRaw('upper(code) = ?', [mb_strtoupper($code)])
            ->first();

        if ($coupon === null) {
            throw $this->rejection('This coupon code is not valid.');
        }

        $this->assertEligible($coupon, $user, $service, $amountMinor, $categoryId, $quantity);

        $discount = $this->discountFor($coupon, $amountMinor);
        $final = max(0, $amountMinor - $discount);

        return [
            'coupon' => $coupon,
            'original_minor' => $amountMinor,
            'discount_minor' => $discount,
            'final_minor' => $final,
            'currency' => (string) data_get($coupon->metadata ?? [], 'currency', 'INR'),
        ];
    }

    /**
     * Validate only; used by the public validation endpoint.
     *
     * @return array{code: string, title: string, discount_type: string, discount_value: int, original_minor: int, discount_minor: int, final_minor: int, currency: string}
     */
    public function preview(
        ?string $code,
        User $user,
        string $service,
        int $amountMinor,
        ?int $categoryId = null,
        int $quantity = 1,
    ): array {
        $result = $this->validate($code, $user, $service, $amountMinor, $categoryId, $quantity);
        $coupon = $result['coupon'];

        return [
            'code' => $coupon->code,
            'title' => $coupon->title,
            'discount_type' => $coupon->discount_type,
            'discount_value' => (int) $coupon->discount_value,
            'original_minor' => $result['original_minor'],
            'discount_minor' => $result['discount_minor'],
            'final_minor' => $result['final_minor'],
            'currency' => $result['currency'],
        ];
    }

    /**
     * Redeem a validated coupon against a payment inside a transaction.
     *
     * @param  array{original_minor: int, discount_minor: int, final_minor: int, currency: string}  $pricing
     */
    public function redeem(
        PromotionalOffer $coupon,
        User $user,
        Payment $payment,
        string $service,
        array $pricing,
        ?ServiceOrder $serviceOrder = null,
    ): CouponRedemption {
        return DB::transaction(function () use ($coupon, $user, $payment, $service, $pricing, $serviceOrder): CouponRedemption {
            $locked = PromotionalOffer::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_active || ($locked->updated_at?->ne($coupon->updated_at) && $locked->used_count === $coupon->used_count) || data_get($locked->metadata, 'recipient_id') !== data_get($coupon->metadata, 'recipient_id')) {
                throw $this->rejection('The coupon has changed. Apply it again.');
            }
            if ($locked->usage_limit !== null && (int) $locked->used_count >= (int) $locked->usage_limit) {
                throw $this->rejection('This coupon has reached its usage limit.');
            }

            $usedByUser = CouponRedemption::query()
                ->where('coupon_id', $locked->id)
                ->where('user_id', $user->id)
                ->whereIn('status', [CouponRedemption::STATUS_APPLIED, CouponRedemption::STATUS_REFUNDED])
                ->count();

            if ($usedByUser >= (int) $locked->per_user_limit) {
                throw $this->rejection('You have already used this coupon.');
            }

            $redeemedSoFar = (int) CouponRedemption::query()
                ->where('coupon_id', $locked->id)
                ->whereIn('status', [CouponRedemption::STATUS_APPLIED, CouponRedemption::STATUS_REFUNDED])
                ->sum('discount_minor');

            if ($locked->campaign_budget_minor !== null
                && $redeemedSoFar + $pricing['discount_minor'] > (int) $locked->campaign_budget_minor) {
                throw $this->rejection('This coupon campaign has exhausted its budget.');
            }

            $locked->increment('used_count');

            return CouponRedemption::query()->create([
                'coupon_id' => $locked->id,
                'user_id' => $user->id,
                'payment_id' => $payment->id,
                'service_order_id' => $serviceOrder?->id,
                'service_type' => $service,
                'original_amount_minor' => $pricing['original_minor'],
                'discount_minor' => $pricing['discount_minor'],
                'final_amount_minor' => $pricing['final_minor'],
                'commission_minor' => 0,
                'currency' => $pricing['currency'],
                'status' => CouponRedemption::STATUS_APPLIED,
                'metadata' => ['payment_public_id' => $payment->public_id],
            ]);
        });
    }

    public function releaseForPayment(Payment $payment): void
    {
        $redemption = CouponRedemption::query()
            ->where('payment_id', $payment->id)
            ->where('status', CouponRedemption::STATUS_APPLIED)
            ->first();

        if ($redemption === null) {
            return;
        }

        DB::transaction(function () use ($redemption): void {
            $coupon = PromotionalOffer::query()->whereKey($redemption->coupon_id)->lockForUpdate()->first();

            if (! CouponRedemption::query()->whereKey($redemption->id)
                ->where('status', CouponRedemption::STATUS_APPLIED)->lockForUpdate()->first()) {
                return;
            }

            if ($coupon !== null && (int) $coupon->used_count > 0) {
                $coupon->decrement('used_count');
            }

            $redemption->update(['status' => CouponRedemption::STATUS_RELEASED]);
        });
    }

    private function assertEligible(
        PromotionalOffer $coupon,
        User $user,
        string $service,
        int $amountMinor,
        ?int $categoryId,
        int $quantity,
    ): void {
        $recipient = data_get($coupon->metadata, 'recipient_id');
        if ($recipient && (int) $recipient !== $user->id) {
            throw $this->rejection('This code is reserved for another account.');
        }
        if (! $coupon->is_active) {
            throw $this->rejection('This coupon is not active.');
        }

        $now = now();

        if ($coupon->starts_at !== null && $coupon->starts_at->isAfter($now)) {
            throw $this->rejection('This coupon is not active yet.');
        }

        if ($coupon->ends_at !== null && $coupon->ends_at->isBefore($now)) {
            throw $this->rejection('This coupon has expired.');
        }

        if ($coupon->applies_to_service !== 'all' && $coupon->applies_to_service !== $service) {
            throw $this->rejection('This coupon cannot be used for this service.');
        }

        if ($coupon->category_id !== null && $coupon->category_id !== $categoryId) {
            throw $this->rejection('This coupon does not apply to this category.');
        }

        if ($amountMinor < (int) $coupon->min_order_minor) {
            throw $this->rejection('Your order does not meet the minimum amount for this coupon.');
        }

        if ($quantity < max(1, (int) $coupon->minimum_quantity)) {
            throw $this->rejection('Your order does not meet the minimum quantity for this coupon.');
        }

        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            throw $this->rejection('This coupon has reached its usage limit.');
        }

        $usedByUser = CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [CouponRedemption::STATUS_APPLIED, CouponRedemption::STATUS_REFUNDED])
            ->count();

        if ($usedByUser >= (int) $coupon->per_user_limit) {
            throw $this->rejection('You have already used this coupon.');
        }

        if ($coupon->campaign_budget_minor !== null) {
            $redeemedSoFar = (int) CouponRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->whereIn('status', [CouponRedemption::STATUS_APPLIED, CouponRedemption::STATUS_REFUNDED])
                ->sum('discount_minor');

            $discount = $this->discountFor($coupon, $amountMinor);

            if ($redeemedSoFar + $discount > (int) $coupon->campaign_budget_minor) {
                throw $this->rejection('This coupon campaign has exhausted its budget.');
            }
        }

        $isNewCustomer = ! $this->hasPurchasedBefore($user);

        if ($coupon->first_purchase_only && ! $isNewCustomer) {
            throw $this->rejection('This coupon is only available on your first purchase.');
        }

        if ($coupon->customer_group === 'new' && ! $isNewCustomer) {
            throw $this->rejection('This coupon is only available to new customers.');
        }

        if ($coupon->customer_group === 'returning' && $isNewCustomer) {
            throw $this->rejection('This coupon is only available to returning customers.');
        }
    }

    private function hasPurchasedBefore(User $user): bool
    {
        return Payment::query()
            ->where('customer_id', $user->id)
            ->whereIn('status', ['captured', 'partially_refunded', 'refunded'])
            ->whereDoesntHave('consultation', fn ($query) => $query
                ->whereIn('status', ['assignment_failed', 'cancelled', 'expired']))
            ->exists();
    }

    private function discountFor(PromotionalOffer $coupon, int $amountMinor): int
    {
        $discount = $coupon->discount_type === 'percent'
            ? intdiv($amountMinor * (int) $coupon->discount_value, $coupon->discount_value > 100 && $coupon->discount_value % 100 === 0 ? 10000 : 100)
            : (int) $coupon->discount_value;

        if ($coupon->max_discount_minor !== null) {
            $discount = min($discount, (int) $coupon->max_discount_minor);
        }

        return max(0, min($discount, $amountMinor));
    }

    private function rejection(string $message): ApiException
    {
        return ApiException::validation($message, ['code' => [$message]]);
    }
}
