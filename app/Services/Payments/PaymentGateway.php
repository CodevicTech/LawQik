<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{provider_order_id: string, checkout: array<string, mixed>}
     */
    public function createOrder(string $orderReference, int $amountMinor, string $currency, array $metadata): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, provider_payment_id: ?string, status: string, raw: array<string, mixed>}
     */
    public function verify(array $data): array;

    /**
     * @return array{provider_payment_id: string, status: string, raw: array<string, mixed>}
     */
    public function capture(string $providerPaymentId, int $amountMinor, string $currency, string $captureReference): array;

    /**
     * @return array{provider_refund_id: string, status: string, raw: array<string, mixed>}
     */
    public function refund(string $providerPaymentId, int $amountMinor, string $currency, string $refundReference): array;

    public function validateSignature(Request $request): bool;

    /**
     * @return array{event_id: string, event_type: string, provider_payment_id: ?string, provider_order_id?: ?string, order_id?: ?string, provider_refund_id?: ?string, data: array<string, mixed>}
     */
    public function parseWebhook(Request $request): array;
}
