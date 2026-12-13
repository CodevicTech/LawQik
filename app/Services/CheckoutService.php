<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\User;

class CheckoutService
{
    public function __construct(
        private readonly ServiceOrderService $serviceOrderService,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * @param  array<string, mixed>  $pricing
     * @param  array<string, mixed>  $metadata
     */
    public function createServiceOrder(User $customer, string $serviceType, array $pricing, array $metadata = []): ServiceOrder
    {
        return $this->serviceOrderService->create($customer, $serviceType, $pricing, $metadata);
    }

    /**
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function startPayment(User $customer, ServiceOrder $serviceOrder, ?string $method = null): array
    {
        return $this->paymentService->createOrderForServiceOrder($customer, $serviceOrder, $method);
    }
}
