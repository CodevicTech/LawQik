<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class CashfreePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'cashfree';
    }

    private function http(): PendingRequest
    {
        $cfg = config('payment.gateways.cashfree');
        if (empty($cfg['app_id']) || empty($cfg['secret']) || ! in_array($cfg['mode'], ['sandbox', 'production'], true)
            || (app()->isProduction() && $cfg['mode'] !== 'production')) {
            throw ApiException::unavailable('Cashfree is not configured for this environment.');
        }

        return Http::baseUrl($cfg['mode'] === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg')
            ->withoutRedirecting()->acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->withHeaders(['x-client-id' => $cfg['app_id'], 'x-client-secret' => $cfg['secret'], 'x-api-version' => '2025-01-01']);
    }

    public function createOrder(string $orderReference, int $amountMinor, string $currency, array $metadata): array
    {
        $user = User::where('public_id', $metadata['customer_public_id'])->firstOrFail();
        $phone = preg_replace('/\D/', '', (string) $user->phone_e164);
        if (! preg_match('/^(?:91)?([6-9]\d{9})$/', $phone, $parts)) {
            throw ApiException::validation('Add a valid Indian mobile number to your profile before paying.');
        }
        if ($currency !== 'INR' || $amountMinor < 100) {
            throw ApiException::validation('Cashfree requires at least ₹1 in INR.');
        }
        $id = 'lq_'.substr(hash('sha256', $orderReference), 0, 36);
        $res = $this->http()->post('orders', [
            'order_id' => $id, 'order_amount' => $amountMinor / 100, 'order_currency' => $currency,
            'customer_details' => ['customer_id' => $user->public_id, 'customer_phone' => $parts[1]],
        ]);
        $session = $res->json('payment_session_id');
        if (! $res->successful() || $res->json('order_id') !== $id || ! is_string($session) || $session === '') {
            throw ApiException::unavailable('Cashfree could not start the payment. Please try again.');
        }

        return ['provider_order_id' => $id, 'checkout' => ['type' => 'cashfree_order', 'order_id' => $id, 'amount_minor' => $amountMinor, 'currency' => $currency,
            'checkout_options' => ['payment_session_id' => $session, 'mode' => config('payment.gateways.cashfree.mode')]]];
    }

    public function verify(array $data): array
    {
        $id = $data['provider_order_id'];
        $res = $this->http()->get('orders/'.rawurlencode($id).'/payments');
        if (! $res->successful() || ! is_array($res->json())) {
            throw ApiException::unavailable('Unable to confirm Cashfree payment. Check your order before retrying.');
        }
        foreach ($res->json() as $p) {
            if (($p['order_id'] ?? null) === $id && ($p['payment_status'] ?? null) === 'SUCCESS' && ! empty($p['cf_payment_id']) &&
                ($p['payment_currency'] ?? null) === $data['currency'] && (int) round(100 * ($p['payment_amount'] ?? 0)) === (int) $data['amount_minor']
                && ($p['is_captured'] ?? true) === true) {
                return ['success' => true, 'provider_payment_id' => (string) $p['cf_payment_id'], 'status' => 'captured',
                    'raw' => ['order_id' => $id, 'id' => (string) $p['cf_payment_id'], 'method' => $p['payment_group'] ?? null]];
            }
        }
        throw ApiException::conflict('Cashfree has not confirmed payment. Check your order before trying again.', 'PAYMENT_PENDING');
    }

    public function capture(string $providerPaymentId, int $amountMinor, string $currency, string $captureReference): array
    {
        throw ApiException::conflict('Cashfree uses automatic capture only.');
    }

    public function refund(string $providerPaymentId, int $amountMinor, string $currency, string $refundReference): array
    {
        $payment = Payment::where('provider', 'cashfree')->where('provider_payment_id', $providerPaymentId)->firstOrFail();
        $id = $payment->provider_order_id;
        $ref = 'rf_'.substr(hash('sha256', $id.'_'.$refundReference), 0, 34);
        $res = $this->http()->post('orders/'.rawurlencode($id).'/refunds', ['refund_amount' => $amountMinor / 100, 'refund_id' => $ref]);
        if (! $res->successful() || $res->json('refund_id') !== $ref || $res->json('order_id') !== $id ||
            ! in_array($res->json('refund_status'), ['SUCCESS', 'PENDING', 'ONHOLD'], true)) {
            throw ApiException::unavailable('Cashfree could not confirm this refund. Check the gateway before retrying.');
        }

        return ['provider_refund_id' => $ref, 'status' => $res->json('refund_status') === 'SUCCESS' ? 'completed' : 'processing', 'raw' => ['refund_id' => $ref]];
    }

    public function validateSignature(Request $request): bool
    {
        $secret = config('payment.gateways.cashfree.secret');
        $time = (string) $request->header('x-webhook-timestamp');

        return filled($secret) && ctype_digit($time) && hash_equals(base64_encode(hash_hmac('sha256', $time.$request->getContent(), $secret, true)), (string) $request->header('x-webhook-signature'));
    }

    public function parseWebhook(Request $request): array
    {
        $body = json_decode($request->getContent(), true);
        $refund = data_get($body, 'data.refund', []);
        $payment = data_get($body, 'data.payment', []);
        $kind = match ($body['type'] ?? '') {
            'PAYMENT_SUCCESS_WEBHOOK' => ($payment['payment_status'] ?? null) === 'SUCCESS' ? 'payment.captured' : 'ignored',
            'REFUND_STATUS_WEBHOOK' => match ($refund['refund_status'] ?? null) {
                'SUCCESS' => 'refund.processed','FAILED','CANCELLED' => 'refund.failed',default => 'ignored'
            },
            default => 'ignored',
        };
        $id = $refund['order_id'] ?? data_get($body, 'data.order.order_id');
        $pid = (string) ($payment['cf_payment_id'] ?? $refund['cf_payment_id'] ?? '');
        $rid = $refund['refund_id'] ?? null;

        return ['event_id' => hash('sha256', json_encode([$kind, $id, $pid, $rid])), 'event_type' => $kind,
            'provider_order_id' => $id, 'provider_payment_id' => $pid, 'provider_refund_id' => $rid, 'data' => ['refund_amount' => $refund['refund_amount'] ?? null]];
    }
}
