<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\Invoice;
use App\Models\LawyerPresence;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\PromotionalOffer;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentManager;
use App\Support\LocalDemo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    /**
     * @var array<int, string>
     */
    private const NON_CAPTURABLE_STATUSES = ['captured', 'refunded', 'partially_refunded'];

    public function __construct(
        private readonly PaymentManager $paymentManager,
        private readonly LedgerService $ledgerService,
        private readonly NotificationService $notificationService,
        private readonly ConsultationService $consultationService,
        private readonly ServiceOrderService $serviceOrderService,
        private readonly CouponService $couponService,
    ) {}

    /**
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function createOrder(User $customer, Consultation $consultation, ?string $method = null, ?string $couponCode = null): array
    {
        if ($consultation->customer_id !== $customer->id) {
            throw ApiException::forbidden('This consultation does not belong to you.');
        }

        if ($consultation->status !== 'pending_payment') {
            throw ApiException::conflict('This consultation does not require payment.', 'PAYMENT_NOT_REQUIRED');
        }

        if (data_get($consultation->price_snapshot, 'rules.document_review') !== null
            && ! Attachment::query()->where('attachable_type', Consultation::class)
                ->where('attachable_id', $consultation->id)->where('purpose', 'document_support')
                ->where('uploaded_by', $customer->id)->exists()) {
            throw ApiException::conflict('Attach the document before paying for its review.', 'DOCUMENT_REQUIRED');
        }

        $existing = Payment::query()
            ->where('consultation_id', $consultation->id)
            ->whereIn('status', ['pending', 'authorized', 'captured'])
            ->latest('id')
            ->first();

        if ($existing !== null && $existing->provider_order_id !== null) {
            $this->assertCouponMatchesExistingPayment($existing, $couponCode);

            return [
                'payment' => $existing,
                'checkout' => (array) data_get($existing->metadata ?? [], 'checkout', []),
            ];
        }

        if (filled($couponCode)) {
            $this->couponService->assertPaidConsultation($consultation);
        }
        $reference = 'consultation_'.$consultation->public_id.'_'.Str::lower(Str::random(8));

        $pricing = $this->couponPricing(
            $customer,
            'consultation',
            (int) $consultation->total_minor - (int) $consultation->tax_minor,
            (int) $consultation->tax_minor,
            $consultation->category_id,
            $couponCode,
        );
        $totalMinor = $pricing['amount_minor'] + $pricing['tax_minor'];

        $covered = $totalMinor === 0 && $pricing['discount_minor'] > 0 && $pricing['coupon'] !== null;
        $gateway = $covered ? null : $this->paymentManager->gateway(LocalDemo::customer($customer) ? 'manual' : null);
        $order = $covered ? ['provider_order_id' => $reference, 'checkout' => ['type' => 'coupon']] : $gateway->createOrder(
            $reference,
            $totalMinor,
            $consultation->currency,
            [
                'consultation_public_id' => $consultation->public_id,
                'customer_public_id' => $customer->public_id,
            ],
        );

        $payment = DB::transaction(function () use ($customer, $consultation, $method, $gateway, $order, $reference, $pricing, $totalMinor): Payment {
            $locked = Consultation::query()->lockForUpdate()->findOrFail($consultation->id);
            if ($locked->status !== 'pending_payment' || Payment::where('consultation_id', $locked->id)->whereIn('status', ['pending', 'authorized', 'captured'])->whereNotNull('provider_order_id')->exists()) {
                throw ApiException::conflict('Checkout has already started. Refresh the booking.', 'PAYMENT_ORDER_EXISTS');
            }
            $payment = Payment::query()->create([
                'public_id' => (string) Str::ulid(),
                'consultation_id' => $consultation->id,
                'customer_id' => $customer->id,
                'amount_minor' => $pricing['amount_minor'],
                'tax_minor' => $pricing['tax_minor'],
                'total_minor' => $totalMinor,
                'discount_minor' => $pricing['discount_minor'],
                'coupon_id' => $pricing['coupon']?->id,
                'currency' => $consultation->currency,
                'provider' => $gateway?->name() ?? 'coupon',
                'provider_order_id' => $order['provider_order_id'],
                'method' => $method,
                'status' => 'pending',
                'metadata' => [
                    'order_reference' => $reference,
                    'checkout' => $order['checkout'],
                    'coupon_code' => $pricing['coupon']?->code,
                ],
            ]);

            PaymentTransaction::query()->create([
                'payment_id' => $payment->id,
                'type' => 'authorization',
                'amount_minor' => $payment->total_minor,
                'currency' => $payment->currency,
                'provider_transaction_id' => $order['provider_order_id'],
                'status' => 'pending',
                'payload' => $order['checkout'],
            ]);

            $this->redeemCoupon($customer, $payment, 'consultation', $pricing);
            if ($gateway === null) {
                return $this->capture($payment, ['coupon_id' => $payment->coupon_id], 'coupon_'.$payment->public_id);
            }

            return $payment;
        });

        return ['payment' => $payment->fresh(), 'checkout' => $order['checkout']];
    }

    /**
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function createOrderForServiceOrder(User $customer, ServiceOrder $serviceOrder, ?string $method = null, ?string $couponCode = null): array
    {
        $this->serviceOrderService->assertOwnedBy($customer, $serviceOrder);

        if ($serviceOrder->status !== ServiceOrder::STATUS_PENDING_PAYMENT) {
            throw ApiException::conflict('This service order does not require payment.', 'PAYMENT_NOT_REQUIRED');
        }

        $existing = $this->serviceOrderService->findActivePayment($serviceOrder);

        if ($existing !== null && $existing->provider_order_id !== null) {
            $this->assertCouponMatchesExistingPayment($existing, $couponCode);

            return [
                'payment' => $existing,
                'checkout' => (array) data_get($existing->metadata ?? [], 'checkout', []),
            ];
        }

        $gateway = $this->paymentManager->gateway(LocalDemo::customer($customer) ? 'manual' : null);
        $reference = 'service_order_'.$serviceOrder->public_id.'_'.Str::lower(Str::random(8));

        $pricing = $this->couponPricing(
            $customer,
            (string) $serviceOrder->service_type,
            (int) $serviceOrder->total_minor - (int) $serviceOrder->tax_minor,
            (int) $serviceOrder->tax_minor,
            null,
            $couponCode,
        );
        $totalMinor = $pricing['amount_minor'] + $pricing['tax_minor'];

        $order = $gateway->createOrder(
            $reference,
            $totalMinor,
            $serviceOrder->currency,
            [
                'service_order_public_id' => $serviceOrder->public_id,
                'service_type' => $serviceOrder->service_type,
                'customer_public_id' => $customer->public_id,
            ],
        );

        $payment = DB::transaction(function () use ($customer, $serviceOrder, $method, $gateway, $order, $reference, $pricing, $totalMinor): Payment {
            $payment = Payment::query()->create([
                'public_id' => (string) Str::ulid(),
                'service_order_id' => $serviceOrder->id,
                'customer_id' => $customer->id,
                'amount_minor' => $pricing['amount_minor'],
                'tax_minor' => $pricing['tax_minor'],
                'total_minor' => $totalMinor,
                'discount_minor' => $pricing['discount_minor'],
                'coupon_id' => $pricing['coupon']?->id,
                'currency' => $serviceOrder->currency,
                'provider' => $gateway->name(),
                'provider_order_id' => $order['provider_order_id'],
                'method' => $method,
                'status' => 'pending',
                'metadata' => [
                    'order_reference' => $reference,
                    'checkout' => $order['checkout'],
                    'coupon_code' => $pricing['coupon']?->code,
                ],
            ]);

            PaymentTransaction::query()->create([
                'payment_id' => $payment->id,
                'type' => 'authorization',
                'amount_minor' => $payment->total_minor,
                'currency' => $payment->currency,
                'provider_transaction_id' => $order['provider_order_id'],
                'status' => 'pending',
                'payload' => $order['checkout'],
            ]);

            $this->redeemCoupon($customer, $payment, (string) $serviceOrder->service_type, $pricing, $serviceOrder);

            return $payment;
        });

        return ['payment' => $payment->fresh(), 'checkout' => $order['checkout']];
    }

    /**
     * Prevent silently dropping a coupon when a pending payment order already
     * exists, and prevent stacking a second coupon on the same order.
     */
    private function assertCouponMatchesExistingPayment(Payment $payment, ?string $couponCode): void
    {
        if ($couponCode === null || trim($couponCode) === '') {
            return;
        }

        if ($payment->coupon_id === null || strcasecmp((string) data_get($payment->metadata, 'coupon_code'), trim($couponCode)) !== 0) {
            throw ApiException::conflict(
                'A payment order already exists without this coupon. Restart checkout to apply it.',
                'PAYMENT_ORDER_EXISTS',
            );
        }
    }

    /**
     * Resolve coupon pricing for a pre-tax amount. Without a coupon the
     * original amount is preserved, keeping existing behaviour unchanged.
     *
     * @return array{coupon: ?PromotionalOffer, amount_minor: int, tax_minor: int, discount_minor: int, pricing: ?array{original_minor: int, discount_minor: int, final_minor: int, currency: string}}
     */
    private function couponPricing(
        User $customer,
        string $service,
        int $preTaxMinor,
        int $taxMinor,
        ?int $categoryId,
        ?string $couponCode,
    ): array {
        if ($couponCode === null || trim($couponCode) === '') {
            return [
                'coupon' => null,
                'amount_minor' => $preTaxMinor,
                'tax_minor' => $taxMinor,
                'discount_minor' => 0,
                'pricing' => null,
            ];
        }

        $result = $this->couponService->validate($couponCode, $customer, $service, $preTaxMinor, $categoryId);

        return [
            'coupon' => $result['coupon'],
            'amount_minor' => $result['final_minor'],
            'tax_minor' => $service === 'consultation' && $result['final_minor'] === 0 ? 0 : $taxMinor,
            'discount_minor' => $result['discount_minor'],
            'pricing' => $result,
        ];
    }

    /**
     * @param  array{coupon: ?PromotionalOffer, amount_minor: int, tax_minor: int, discount_minor: int, pricing: ?array<string, mixed>}  $pricing
     */
    private function redeemCoupon(User $customer, Payment $payment, string $service, array $pricing, ?ServiceOrder $serviceOrder = null): void
    {
        if ($pricing['coupon'] === null || $pricing['pricing'] === null) {
            return;
        }

        $this->couponService->redeem($pricing['coupon'], $customer, $payment, $service, [
            'original_minor' => (int) $pricing['pricing']['original_minor'],
            'discount_minor' => (int) $pricing['pricing']['discount_minor'],
            'final_minor' => (int) $pricing['pricing']['final_minor'],
            'currency' => (string) $pricing['pricing']['currency'],
        ], $serviceOrder);
    }

    public function verify(User $customer, Payment $payment, array $data): Payment
    {
        if ($payment->customer_id !== $customer->id) {
            throw ApiException::forbidden();
        }

        if ($payment->provider === 'coupon' && $payment->status === 'captured') {
            return $payment;
        }
        $gateway = $this->paymentManager->gateway($payment->provider);
        if ($payment->provider === 'cashfree' && in_array($payment->status, self::NON_CAPTURABLE_STATUSES, true)) {
            return $payment;
        }
        $result = $gateway->verify([
            'amount_minor' => $payment->total_minor, 'currency' => $payment->currency,
            'provider_order_id' => $payment->provider === 'cashfree' ? $payment->provider_order_id : ($data['provider_order_id'] ?? $payment->provider_order_id),
            'provider_payment_id' => $data['provider_payment_id'] ?? $payment->provider_payment_id,
            'signature' => $data['signature'] ?? null,
        ]);

        if (! $result['success']) {
            $payment->update([
                'status' => 'failed',
                'failed_at' => now(),
                'metadata' => array_merge($payment->metadata ?? [], ['last_verification' => $result['raw']]),
            ]);

            throw ApiException::badRequest('The payment could not be verified.', 'PAYMENT_FAILED', $result['raw']);
        }

        if (in_array($payment->status, self::NON_CAPTURABLE_STATUSES, true)) {
            return $payment;
        }

        return $this->capture($payment, $result['raw'], $result['provider_payment_id']);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public function capture(Payment $payment, array $raw = [], ?string $providerPaymentId = null): Payment
    {
        if (in_array($payment->status, self::NON_CAPTURABLE_STATUSES, true)) {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $raw, $providerPaymentId): Payment {
            if ($payment->provider === 'cashfree') {
                $payment = Payment::lockForUpdate()->findOrFail($payment->id);
                if (in_array($payment->status, self::NON_CAPTURABLE_STATUSES, true)) {
                    return $payment;
                }
                if (($raw['order_id'] ?? null) !== $payment->provider_order_id || ! $providerPaymentId) {
                    throw ApiException::conflict('Cashfree payment verification required.');
                }
            }
            $payment->update([
                'status' => 'captured',
                'captured_at' => now(),
                'authorized_at' => $payment->authorized_at ?? now(),
                'provider_payment_id' => $providerPaymentId ?? $payment->provider_payment_id ?? data_get($raw, 'id'),
                'metadata' => array_merge($payment->metadata ?? [], ['capture' => $raw]),
            ]);

            $this->recordCaptureTransaction($payment, $raw);

            $this->ledgerService->postCapture($payment->fresh());

            if ($payment->consultation_id !== null) {
                Invoice::query()->firstOrCreate(
                    [
                        'consultation_id' => $payment->consultation_id,
                        'invoice_type' => 'customer',
                    ],
                    [
                        'public_id' => (string) Str::ulid(),
                        'subject_user_id' => $payment->customer_id,
                        'amount_minor' => $payment->amount_minor,
                        'tax_minor' => $payment->tax_minor,
                        'currency' => $payment->currency,
                    ],
                );

                $this->consultationService->activateAfterPayment($payment->consultation);
            } elseif ($payment->service_order_id !== null) {
                Invoice::query()->firstOrCreate(
                    [
                        'service_order_id' => $payment->service_order_id,
                        'invoice_type' => 'customer',
                    ],
                    [
                        'public_id' => (string) Str::ulid(),
                        'subject_user_id' => $payment->customer_id,
                        'amount_minor' => $payment->amount_minor,
                        'tax_minor' => $payment->tax_minor,
                        'currency' => $payment->currency,
                    ],
                );

                $this->serviceOrderService->activateAfterPayment($payment->serviceOrder);
            }

            $this->notificationService->notify(
                $payment->customer,
                'payment.captured',
                $payment->provider === 'coupon' ? 'Coupon redeemed' : 'Payment received',
                $payment->provider === 'coupon' ? 'Your consultation is covered in full.' : 'Your payment has been confirmed.',
                array_filter([
                    'payment_public_id' => $payment->public_id,
                    'service_order_public_id' => $payment->service_order_id !== null ? $payment->serviceOrder?->public_id : null,
                ]),
            );

            return $payment->fresh();
        });
    }

    /**
     * Skip a redundant capture row when the provider reuses an identifier, so
     * the globally unique provider_transaction_id constraint cannot turn a
     * valid webhook into a failed job. Transaction rows are immutable.
     *
     * @param  array<string, mixed>  $raw
     */
    private function recordCaptureTransaction(Payment $payment, array $raw): void
    {
        if (PaymentTransaction::query()
            ->where('provider_transaction_id', $payment->provider_payment_id)
            ->exists()) {
            return;
        }

        PaymentTransaction::query()->create([
            'payment_id' => $payment->id,
            'type' => 'capture',
            'amount_minor' => $payment->total_minor,
            'currency' => $payment->currency,
            'provider_transaction_id' => $payment->provider_payment_id,
            'status' => 'success',
            'payload' => $raw,
        ]);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public function authorize(Payment $payment, array $raw = []): Payment
    {
        if (in_array($payment->status, ['authorized', 'captured'], true)) {
            return $payment;
        }

        $payment->update([
            'status' => 'authorized',
            'authorized_at' => now(),
            'provider_payment_id' => $payment->provider_payment_id ?? data_get($raw, 'id'),
            'metadata' => array_merge($payment->metadata ?? [], ['authorization' => $raw]),
        ]);

        return $payment->fresh();
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public function markFailed(Payment $payment, array $raw = []): Payment
    {
        if ($payment->status === 'captured') {
            return $payment;
        }

        $payment->update([
            'status' => 'failed',
            'failed_at' => now(),
            'metadata' => array_merge($payment->metadata ?? [], ['failure' => $raw]),
        ]);

        PaymentTransaction::query()->create([
            'payment_id' => $payment->id,
            'type' => 'void',
            'amount_minor' => $payment->total_minor,
            'currency' => $payment->currency,
            'status' => 'failed',
            'payload' => $raw,
        ]);

        if ($payment->consultation_id !== null) {
            if ($payment->consultation?->status === 'pending_payment') {
                $payment->consultation->update(['status' => 'cancelled', 'cancellation_reason' => 'payment_failed']);
            }
        } elseif ($payment->service_order_id !== null) {
            $this->serviceOrderService->markFailed($payment->serviceOrder);
        }

        $this->couponService->releaseForPayment($payment);

        return $payment->fresh();
    }

    public function refund(Payment $payment, int $amountMinor, string $reason, ?User $actor = null): Refund
    {
        return DB::transaction(function () use ($payment, $amountMinor, $reason, $actor): Refund {
            // Cancellation already locks the subject first. Use the same lock order
            // for direct refunds and serialize refund caps on the payment row.
            if ($payment->consultation_id !== null) {
                Consultation::query()->lockForUpdate()->findOrFail($payment->consultation_id);
            } elseif ($payment->service_order_id !== null) {
                ServiceOrder::query()->lockForUpdate()->findOrFail($payment->service_order_id);
            }
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($payment->status, ['captured', 'partially_refunded'], true)) {
                throw ApiException::conflict('Only captured payments can be refunded.', 'PAYMENT_NOT_REFUNDED');
            }

            $activeRefunds = Refund::query()
                ->where('payment_id', $payment->id)
                ->whereIn('status', ['requested', 'approved', 'processing', 'completed']);

            $duplicate = (clone $activeRefunds)->where('reason', $reason)->exists();
            if ($duplicate) {
                throw ApiException::conflict('A refund already exists for this reason.', 'REFUND_ALREADY_EXISTS');
            }

            $refunded = (int) (clone $activeRefunds)->sum('amount_minor');

            if ($refunded + $amountMinor > (int) $payment->total_minor) {
                throw ApiException::conflict('Refund exceeds the captured amount.', 'REFUND_EXCEEDS_PAID_AMOUNT');
            }

            $gateway = $this->paymentManager->gateway($payment->provider);
            $refund = Refund::query()->create([
                'public_id' => (string) Str::ulid(),
                'payment_id' => $payment->id,
                'consultation_id' => $payment->consultation_id,
                'service_order_id' => $payment->service_order_id,
                'amount_minor' => $amountMinor,
                'currency' => $payment->currency,
                'reason' => $reason,
                'status' => 'requested',
                'requested_by' => $actor?->id,
                'approved_by' => $actor?->id,
            ]);

            $result = $gateway->refund(
                (string) $payment->provider_payment_id,
                $amountMinor,
                $payment->currency,
                $payment->provider === 'cashfree' ? ($refunded.'_'.$amountMinor.'_'.$reason) : $refund->public_id,
            );

            $refund->update([
                'status' => $result['status'],
                'provider_refund_id' => $result['provider_refund_id'],
                'processed_at' => $result['status'] === 'completed' ? now() : null,
            ]);

            PaymentTransaction::query()->create([
                'payment_id' => $payment->id,
                'type' => 'refund',
                'amount_minor' => $amountMinor,
                'currency' => $payment->currency,
                'provider_transaction_id' => $payment->provider === 'cashfree' && $result['status'] === 'processing' ? 'pending_'.$result['provider_refund_id'] : $result['provider_refund_id'],
                'status' => $result['status'] === 'completed' ? 'success' : 'pending',
                'payload' => $result['raw'],
            ]);

            if ($payment->provider !== 'cashfree' || $result['status'] === 'completed') {
                $this->settleRefund($payment, $refund, $actor);
            }

            return $refund->fresh();
        });
    }

    private function settleRefund(Payment $payment, Refund $refund, ?User $actor): void
    {
        $totalRefunded = (int) Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', $payment->provider === 'cashfree' ? ['completed'] : ['processing', 'completed'])
            ->sum('amount_minor');

        $payment->update([
            'status' => $totalRefunded >= (int) $payment->total_minor ? 'refunded' : 'partially_refunded',
        ]);

        $this->ledgerService->postRefund($refund->fresh());

        if ($payment->status === 'refunded') {
            if ($payment->consultation_id !== null) {
                $booking = Consultation::query()
                    ->whereKey($payment->consultation_id)
                    ->whereNotIn('status', [
                        'assignment_failed',
                        'completed',
                        'cancelled',
                        'canceled',
                        'rejected',
                        'expired',
                        'ended',
                        'refunded',
                    ])
                    ->first();
                if ($booking !== null) {
                    if ($this->consultationService->currentCallSession($booking) !== null) {
                        $this->consultationService->endCall($booking);
                    }
                    if ($booking->mode === 'instant' && in_array($booking->status, ['accepted', 'active'], true)) {
                        LawyerPresence::query()->where('lawyer_profile_id', $booking->lawyer_profile_id)
                            ->where('current_load', '>', 0)->decrement('current_load');
                    }
                    $from = $booking->status;
                    $this->consultationService->transition($booking, 'refunded', 'system', $actor?->id, $from);
                    $this->consultationService->publishStatus($booking, $from, 'refunded');
                }
            } elseif ($payment->service_order_id !== null) {
                $this->serviceOrderService->markRefunded($payment->serviceOrder);
            }
        }

        $this->notificationService->notify(
            $payment->customer,
            'refund.completed',
            'Refund processed',
            'Your refund has been processed.',
            ['refund_public_id' => $refund->public_id],
        );

    }

    private function cashfreeRefund(Payment $payment, array $payload, bool $success): void
    {
        DB::transaction(function () use ($payment, $payload, $success) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $refund = Refund::where('payment_id', $payment->id)->where('provider_refund_id', $payload['provider_refund_id'])->lockForUpdate()->firstOrFail();
            if ($refund->status !== 'processing') {
                return;
            }
            if ((int) round(100 * data_get($payload, 'data.refund_amount', 0)) !== (int) $refund->amount_minor) {
                throw ApiException::conflict('Cashfree refund amount mismatch.');
            }
            $refund->update(['status' => $success ? 'completed' : 'failed', 'processed_at' => now()]);
            PaymentTransaction::create(['payment_id' => $payment->id, 'type' => 'refund', 'amount_minor' => $refund->amount_minor,
                'currency' => $payment->currency, 'provider_transaction_id' => $refund->provider_refund_id,
                'status' => $success ? 'success' : 'failed', 'payload' => ['refund_id' => $refund->provider_refund_id]]);
            if ($success) {
                $this->settleRefund($payment, $refund, null);
            }
        });
    }

    public function processWebhookEvent(WebhookEvent $event): void
    {
        $payload = is_array($event->payload) ? $event->payload : [];
        $type = $event->event_type;
        $payment = $this->findPayment($event->provider, $payload);

        try {
            if ($payment === null) {
                throw ApiException::notFound('No matching payment for webhook event.');
            }

            if ($event->provider === 'cashfree') {
                if (! $event->signature_valid || $payment->provider_order_id !== ($payload['provider_order_id'] ?? null)) {
                    throw ApiException::badRequest('Invalid Cashfree event.');
                }
                if ($type === 'payment.captured') {
                    $this->verify($payment->customer, $payment, []);
                } elseif (in_array($type, ['refund.processed', 'refund.failed'], true)) {
                    $this->cashfreeRefund($payment, $payload, $type === 'refund.processed');
                }
            } elseif (str_contains($type, 'chargeback')) {
                if ($payment->consultation_id !== null) {
                    if (! $payment->consultation->dispute()->exists()) {
                        Dispute::query()->create([
                            'public_id' => (string) Str::ulid(),
                            'consultation_id' => $payment->consultation_id,
                            'opened_by' => $payment->customer_id,
                            'reason' => 'Chargeback opened by payment provider.',
                        ]);
                    }
                } elseif ($payment->service_order_id !== null
                    && ! Dispute::query()->where('service_order_id', $payment->service_order_id)->exists()) {
                    Dispute::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'service_order_id' => $payment->service_order_id,
                        'opened_by' => $payment->customer_id,
                        'reason' => 'Chargeback opened by payment provider.',
                    ]);
                }
                $payment->update([
                    'status' => 'chargeback',
                    'metadata' => array_merge($payment->metadata ?? [], ['chargeback' => $payload]),
                ]);
            } elseif (str_contains($type, 'refund')) {
                $providerRefundId = (string) (data_get($payload, 'provider_refund_id') ?? data_get($payload, 'data.object.id') ?? '');
                $refund = Refund::query()->where('provider_refund_id', $providerRefundId)->first();

                if ($refund !== null && str_contains($type, 'failed')) {
                    $refund->update(['status' => 'failed']);
                } elseif ($refund !== null) {
                    $refund->update(['status' => 'completed', 'processed_at' => now()]);
                }
            } elseif (str_contains($type, 'failed')) {
                $this->markFailed($payment, $payload);
            } elseif (str_contains($type, 'captured') || str_contains($type, 'succeeded')) {
                $this->capture($payment, $payload, data_get($payload, 'provider_payment_id'));
            } elseif (str_contains($type, 'authorized')) {
                $this->authorize($payment, $payload);
            }

            $event->update([
                'status' => 'processed',
                'attempts' => (int) $event->attempts + 1,
                'processed_at' => now(),
                'error' => null,
            ]);
        } catch (\Throwable $exception) {
            $event->update([
                'status' => 'failed',
                'attempts' => (int) $event->attempts + 1,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findPayment(string $provider, array $payload): ?Payment
    {
        $paymentId = data_get($payload, 'provider_payment_id');
        $orderId = data_get($payload, 'provider_order_id') ?? data_get($payload, 'order_id');

        return Payment::query()
            ->where('provider', $provider)
            ->where(function ($query) use ($paymentId, $orderId): void {
                $query->when($paymentId, fn ($q) => $q->where('provider_payment_id', $paymentId)
                    ->orWhere('provider_order_id', $paymentId))
                    ->when($orderId, fn ($q) => $q->orWhere('provider_order_id', $orderId));
            })
            ->latest('id')
            ->first();
    }
}
