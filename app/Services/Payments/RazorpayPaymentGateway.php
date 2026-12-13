<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class RazorpayPaymentGateway implements PaymentGateway
{
    private const CHECKOUT_METHODS = ['upi', 'card', 'netbanking'];

    private const CAPTURED_STATUS = 'captured';

    public function name(): string
    {
        return 'razorpay';
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{provider_order_id: string, checkout: array<string, mixed>}
     */
    public function createOrder(string $orderReference, int $amountMinor, string $currency, array $metadata): array
    {
        $method = $this->normalizeMethod($metadata['method'] ?? null);
        $prefill = $this->prefill($metadata);
        $notes = $this->notes($metadata);
        $keyId = (string) config('payment.gateways.razorpay.key_id');

        $response = $this->http()->post('/orders', [
            'amount' => $amountMinor,
            'currency' => $currency,
            'receipt' => $orderReference,
            'notes' => $notes,
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the order.', 'PAYMENT_PROVIDER_ERROR', $response->json());
        }

        $payload = $response->json();
        $providerOrderId = (string) ($payload['id'] ?? '');

        return [
            'provider_order_id' => $providerOrderId,
            'checkout' => [
                'type' => 'razorpay_order',
                'order_id' => $providerOrderId,
                'key_id' => $keyId,
                'amount' => $amountMinor,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'method' => $method,
                'checkout_options' => $this->checkoutOptions($providerOrderId, $amountMinor, $currency, $keyId, $method, $prefill, $notes),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, provider_payment_id: ?string, status: string, raw: array<string, mixed>}
     */
    public function verify(array $data): array
    {
        $orderId = trim((string) ($data['provider_order_id'] ?? ''));
        $paymentId = trim((string) ($data['provider_payment_id'] ?? ''));
        $signature = trim((string) ($data['signature'] ?? ''));
        $secret = (string) config('payment.gateways.razorpay.key_secret');

        if ($orderId === '' || $paymentId === '' || $signature === '' || $secret === '') {
            return $this->verificationFailure(
                'Payment verification data is incomplete.',
                ['reason' => 'missing_verification_data'],
                $paymentId,
            );
        }

        $expectedSignature = hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);
        if (! hash_equals($expectedSignature, $signature)) {
            return $this->verificationFailure(
                'Payment signature is invalid.',
                ['reason' => 'signature_mismatch'],
                $paymentId,
            );
        }

        $orderResponse = $this->http()->get('/orders/'.rawurlencode($orderId));
        if (! $orderResponse->successful()) {
            return $this->verificationFailure(
                'Payment order could not be verified.',
                ['reason' => 'order_lookup_failed', 'response' => $orderResponse->json()],
                $paymentId,
            );
        }

        $order = $orderResponse->json();
        if (! is_array($order)) {
            return $this->verificationFailure(
                'Payment order response is invalid.',
                ['reason' => 'invalid_order_response'],
                $paymentId,
            );
        }

        $expectedAmount = (int) ($order['amount'] ?? 0);
        $expectedCurrency = strtoupper((string) ($order['currency'] ?? ''));

        if ((string) ($order['id'] ?? '') !== $orderId || $expectedAmount <= 0 || $expectedCurrency === '') {
            return $this->verificationFailure(
                'Payment order does not match the verification request.',
                ['reason' => 'order_mismatch', 'order' => $order],
                $paymentId,
            );
        }

        $suppliedAmount = $data['amount_minor'] ?? $data['amount'] ?? null;
        if ($suppliedAmount !== null && (int) $suppliedAmount !== $expectedAmount) {
            return $this->verificationFailure(
                'Payment amount does not match the order amount.',
                ['reason' => 'amount_mismatch', 'expected_amount_minor' => $expectedAmount, 'supplied_amount_minor' => (int) $suppliedAmount],
                $paymentId,
            );
        }

        $suppliedCurrency = $data['currency'] ?? null;
        if ($suppliedCurrency !== null && strtoupper((string) $suppliedCurrency) !== $expectedCurrency) {
            return $this->verificationFailure(
                'Payment currency does not match the order currency.',
                ['reason' => 'currency_mismatch', 'expected_currency' => $expectedCurrency, 'supplied_currency' => (string) $suppliedCurrency],
                $paymentId,
            );
        }

        $paymentResponse = $this->http()->get('/payments/'.rawurlencode($paymentId));
        if (! $paymentResponse->successful()) {
            return $this->verificationFailure(
                'Payment could not be verified with the provider.',
                ['reason' => 'payment_lookup_failed', 'response' => $paymentResponse->json()],
                $paymentId,
            );
        }

        $payment = $paymentResponse->json();
        if (! is_array($payment)) {
            return $this->verificationFailure(
                'Payment response is invalid.',
                ['reason' => 'invalid_payment_response'],
                $paymentId,
            );
        }

        if ((string) ($payment['id'] ?? '') !== $paymentId) {
            return $this->verificationFailure(
                'Payment id does not match the verification request.',
                ['reason' => 'payment_id_mismatch', 'payment' => $payment],
                $paymentId,
            );
        }

        if ((string) ($payment['order_id'] ?? '') !== $orderId) {
            return $this->verificationFailure(
                'Payment does not belong to the verified order.',
                ['reason' => 'payment_order_mismatch', 'payment' => $payment],
                $paymentId,
            );
        }

        if ((int) ($payment['amount'] ?? -1) !== $expectedAmount) {
            return $this->verificationFailure(
                'Payment amount does not match the order amount.',
                ['reason' => 'amount_mismatch', 'expected_amount_minor' => $expectedAmount, 'payment' => $payment],
                $paymentId,
            );
        }

        if (strtoupper((string) ($payment['currency'] ?? '')) !== $expectedCurrency) {
            return $this->verificationFailure(
                'Payment currency does not match the order currency.',
                ['reason' => 'currency_mismatch', 'expected_currency' => $expectedCurrency, 'payment' => $payment],
                $paymentId,
            );
        }

        $status = (string) ($payment['status'] ?? 'unknown');
        $success = $status === self::CAPTURED_STATUS;

        return [
            'success' => $success,
            'provider_payment_id' => $paymentId,
            'status' => $status,
            'raw' => array_merge($payment, [
                'order' => $order,
                'expected_amount_minor' => $expectedAmount,
                'expected_currency' => $expectedCurrency,
                'verification_error' => $success ? null : 'payment_not_captured',
            ]),
        ];
    }

    /**
     * @return array{provider_payment_id: string, status: string, raw: array<string, mixed>}
     */
    public function capture(string $providerPaymentId, int $amountMinor, string $currency, string $captureReference): array
    {
        $response = $this->http()->post('/payments/'.rawurlencode($providerPaymentId).'/capture', [
            'amount' => $amountMinor,
            'currency' => strtoupper($currency),
            'notes' => ['capture_reference' => $captureReference],
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the capture.', 'PAYMENT_CAPTURE_FAILED', $response->json());
        }

        $payload = $response->json();

        return [
            'provider_payment_id' => (string) ($payload['id'] ?? $providerPaymentId),
            'status' => (string) ($payload['status'] ?? self::CAPTURED_STATUS),
            'raw' => is_array($payload) ? $payload : [],
        ];
    }

    /**
     * @return array{provider_refund_id: string, status: string, raw: array<string, mixed>}
     */
    public function refund(string $providerPaymentId, int $amountMinor, string $currency, string $refundReference): array
    {
        $response = $this->http()->post('/refunds', [
            'payment_id' => $providerPaymentId,
            'amount' => $amountMinor,
            'notes' => ['refund_reference' => $refundReference],
        ]);

        if (! $response->successful()) {
            throw ApiException::unavailable('Payment provider rejected the refund.', 'REFUND_PROVIDER_ERROR', $response->json());
        }

        $payload = $response->json();

        return [
            'provider_refund_id' => (string) ($payload['id'] ?? ''),
            'status' => ($payload['status'] ?? null) === 'processed' ? 'completed' : 'processing',
            'raw' => $payload,
        ];
    }

    public function validateSignature(Request $request): bool
    {
        $secret = (string) config('payment.gateways.razorpay.webhook_secret');
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $body = $request->getContent();

        if ($secret === '' || $signature === '') {
            return false;
        }

        if (! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            return false;
        }

        $payload = json_decode($body, true);
        $timestamp = is_array($payload) ? ($payload['created_at'] ?? null) : null;

        if (! is_numeric($timestamp)) {
            throw ApiException::badRequest('Webhook timestamp is invalid.', 'WEBHOOK_TIMESTAMP_INVALID');
        }

        $freshnessSeconds = (int) config('payment.webhook.freshness_seconds', 300);
        if (abs(time() - (int) $timestamp) > $freshnessSeconds) {
            throw ApiException::badRequest('Webhook timestamp is outside the accepted window.', 'WEBHOOK_TIMESTAMP_STALE');
        }

        return true;
    }

    /**
     * @return array{event_id: string, event_type: string, provider_payment_id: ?string, provider_order_id: ?string, order_id: ?string, provider_refund_id: ?string, data: array<string, mixed>}
     */
    public function parseWebhook(Request $request): array
    {
        $payload = $request->json()->all();
        $payment = data_get($payload, 'payload.payment.entity');
        $order = data_get($payload, 'payload.order.entity');
        $orderId = is_array($payment) ? ($payment['order_id'] ?? null) : (is_array($order) ? ($order['id'] ?? null) : null);
        $paymentId = is_array($payment) ? ($payment['id'] ?? null) : null;

        return [
            'event_id' => (string) ($payload['event_id'] ?? ''),
            'event_type' => (string) ($payload['event'] ?? 'unknown'),
            'provider_payment_id' => is_string($paymentId) ? $paymentId : null,
            'provider_order_id' => is_string($orderId) ? $orderId : null,
            'order_id' => is_string($orderId) ? $orderId : null,
            'provider_refund_id' => data_get($payload, 'payload.refund.entity.id'),
            'data' => $payload,
        ];
    }

    private function http(): PendingRequest
    {
        $keyId = (string) config('payment.gateways.razorpay.key_id');
        $keySecret = (string) config('payment.gateways.razorpay.key_secret');

        if ($keyId === '' || $keySecret === '') {
            throw ApiException::unavailable('Razorpay is not configured.', 'PAYMENT_GATEWAY_NOT_CONFIGURED');
        }

        return Http::baseUrl((string) config('payment.gateways.razorpay.base_url'))
            ->withBasicAuth($keyId, $keySecret)
            ->acceptJson()
            ->asJson();
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{success: false, provider_payment_id: ?string, status: string, raw: array<string, mixed>}
     */
    private function verificationFailure(string $reason, array $details = [], ?string $providerPaymentId = null): array
    {
        return [
            'success' => false,
            'provider_payment_id' => $providerPaymentId,
            'status' => 'failed',
            'raw' => array_merge(['reason' => $reason], $details),
        ];
    }

    private function normalizeMethod(mixed $method): ?string
    {
        if (! is_string($method)) {
            return null;
        }

        $method = strtolower(trim($method));
        $method = match ($method) {
            'cards' => 'card',
            'net_banking', 'net-banking' => 'netbanking',
            default => $method,
        };

        return in_array($method, self::CHECKOUT_METHODS, true) ? $method : null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function prefill(array $metadata): array
    {
        $source = $metadata['prefill'] ?? [];
        $source = is_array($source) ? $source : [];
        $aliases = [
            'name' => ['name', 'customer_name'],
            'email' => ['email', 'customer_email'],
            'contact' => ['contact', 'customer_phone', 'phone'],
            'vpa' => ['vpa', 'upi_id'],
            'bank' => ['bank', 'bank_code'],
        ];
        $prefill = [];

        foreach ($aliases as $target => $keys) {
            foreach ($keys as $key) {
                $value = $source[$key] ?? $metadata[$key] ?? null;

                if (is_scalar($value) && trim((string) $value) !== '') {
                    $prefill[$target] = (string) $value;
                    break;
                }
            }
        }

        return $prefill;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function notes(array $metadata): array
    {
        $source = $metadata['notes'] ?? $metadata;
        $source = is_array($source) ? $source : [];
        $excluded = ['method', 'prefill', 'notes', 'key_id', 'key_secret', 'secret', 'api_key', 'api_secret', 'token'];
        $notes = [];

        foreach ($source as $key => $value) {
            if (in_array(strtolower((string) $key), $excluded, true) || ! is_scalar($value)) {
                continue;
            }

            $notes[(string) $key] = (string) $value;
        }

        return $notes;
    }

    /**
     * @param  array<string, string>  $prefill
     * @param  array<string, string>  $notes
     * @return array<string, mixed>
     */
    private function checkoutOptions(
        string $providerOrderId,
        int $amountMinor,
        string $currency,
        string $keyId,
        ?string $method,
        array $prefill,
        array $notes,
    ): array {
        $enabledMethods = $method === null
            ? array_fill_keys(self::CHECKOUT_METHODS, true)
            : [$method => true];

        $options = [
            'key' => $keyId,
            'order_id' => $providerOrderId,
            'amount' => $amountMinor,
            'currency' => $currency,
            'name' => (string) config('app.name', 'Legal Advice'),
            'description' => 'Legal consultation payment',
            'method' => $enabledMethods,
            'prefill' => $prefill,
            'notes' => $notes,
            'theme' => ['color' => '#0F766E'],
        ];

        if ($method === 'upi') {
            $options['upi'] = ['flow' => isset($prefill['vpa']) ? 'collect' : 'intent'];
        }

        return $options;
    }
}
