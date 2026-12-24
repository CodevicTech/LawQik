<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Exceptions\ApiException;

class PaymentManager
{
    public const SUPPORTED_GATEWAYS = ['stripe', 'razorpay', 'cashfree', 'manual'];

    public function isSupported(?string $name): bool
    {
        return $name !== null && in_array($name, self::SUPPORTED_GATEWAYS, true);
    }

    public function gateway(?string $name = null): PaymentGateway
    {
        return match ($name ?? config('payment.default_gateway', 'stripe')) {
            'cashfree' => new CashfreePaymentGateway,
            'stripe' => new StripePaymentGateway,
            'razorpay' => new RazorpayPaymentGateway,
            'manual' => new ManualPaymentGateway,
            default => throw ApiException::unavailable('Unsupported payment gateway.', 'PAYMENT_GATEWAY_UNSUPPORTED'),
        };
    }
}
