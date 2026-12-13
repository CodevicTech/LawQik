<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\AiCreditPackage;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\User;

class AiCreditService
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * @return array{order: ServiceOrder, payment: Payment, checkout: array<string, mixed>}
     */
    public function purchase(User $customer, string $packageCode, ?string $couponCode = null): array
    {
        $package = AiCreditPackage::query()
            ->where('code', mb_strtoupper(trim($packageCode)))
            ->where('is_active', true)
            ->first();

        if ($package === null) {
            throw ApiException::notFound('This AI credit package is not available.', 'AI_PACKAGE_NOT_FOUND');
        }

        $total = (int) $package->price_minor;
        $order = $this->checkoutService->createServiceOrder($customer, 'ai_credits', [
            'amount_minor' => $total,
            'tax_minor' => 0,
            'total_minor' => $total,
            'currency' => $package->currency,
            'platform_commission_minor' => 0,
            'lawyer_payout_minor' => 0,
            'price_snapshot' => [
                'ai_credit_package' => [
                    'id' => $package->id,
                    'code' => $package->code,
                    'credits' => (int) $package->credits,
                    'price_minor' => $total,
                    'currency' => $package->currency,
                ],
            ],
        ], [
            'ai_credit_package_id' => $package->id,
            'credits' => (int) $package->credits,
            'non_withdrawable' => true,
        ]);

        $result = $this->paymentService->createOrderForServiceOrder($customer, $order, null, $couponCode);

        return [
            'order' => $order,
            'payment' => $result['payment'],
            'checkout' => $result['checkout'],
        ];
    }
}
