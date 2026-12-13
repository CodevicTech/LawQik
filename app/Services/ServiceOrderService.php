<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\ServiceOrderFailed;
use App\Events\ServiceOrderPaid;
use App\Events\ServiceOrderRefunded;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ServiceOrderService
{
    /**
     * @param  array{
     *     amount_minor: int,
     *     tax_minor?: int,
     *     discount_minor?: int,
     *     total_minor: int,
     *     platform_commission_minor?: int,
     *     lawyer_payout_minor?: int,
     *     currency?: string,
     *     price_snapshot?: array<string, mixed>,
     *     metadata?: array<string, mixed>,
     *     expires_at?: \DateTimeInterface|null
     * }  $pricing
     * @param  array<string, mixed>  $metadata
     */
    public function create(User $customer, string $serviceType, array $pricing, array $metadata = []): ServiceOrder
    {
        $amount = (int) $pricing['amount_minor'];
        $tax = (int) ($pricing['tax_minor'] ?? 0);
        $discount = (int) ($pricing['discount_minor'] ?? 0);
        $total = (int) $pricing['total_minor'];

        if ($amount < 0 || $tax < 0 || $discount < 0 || $total < 0) {
            throw ApiException::badRequest('Service order amounts cannot be negative.', 'INVALID_SERVICE_ORDER_AMOUNT');
        }

        if ($amount + $tax - $discount !== $total) {
            throw ApiException::badRequest('Service order totals are inconsistent.', 'INVALID_SERVICE_ORDER_TOTAL');
        }

        return DB::transaction(function () use ($customer, $serviceType, $pricing, $metadata, $amount, $tax, $discount, $total): ServiceOrder {
            $order = ServiceOrder::query()->create([
                'customer_id' => $customer->id,
                'service_type' => $serviceType,
                'service_id' => $pricing['service_id'] ?? null,
                'status' => ServiceOrder::STATUS_PENDING_PAYMENT,
                'amount_minor' => $amount,
                'tax_minor' => $tax,
                'discount_minor' => $discount,
                'total_minor' => $total,
                'platform_commission_minor' => (int) ($pricing['platform_commission_minor'] ?? 0),
                'lawyer_payout_minor' => (int) ($pricing['lawyer_payout_minor'] ?? 0),
                'currency' => $pricing['currency'] ?? 'INR',
                'price_snapshot' => $pricing['price_snapshot'] ?? [],
                'metadata' => $metadata,
                'expires_at' => $pricing['expires_at'] ?? now()->addHours(24),
            ]);

            $this->recordEvent($order, 'created', null, $order->status, $customer, [
                'service_type' => $serviceType,
            ]);

            return $order;
        });
    }

    public function assertOwnedBy(User $customer, ServiceOrder $serviceOrder): void
    {
        if ($serviceOrder->customer_id !== $customer->id) {
            throw ApiException::forbidden('This service order does not belong to you.');
        }
    }

    public function findActivePayment(ServiceOrder $serviceOrder): ?Payment
    {
        return Payment::query()
            ->where('service_order_id', $serviceOrder->id)
            ->whereIn('status', ['pending', 'authorized', 'captured'])
            ->latest('id')
            ->first();
    }

    public function activateAfterPayment(ServiceOrder $serviceOrder): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder): ServiceOrder {
            $locked = ServiceOrder::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ServiceOrder::STATUS_PENDING_PAYMENT) {
                return $locked;
            }

            $previous = $locked->status;
            $locked->update([
                'status' => ServiceOrder::STATUS_PAID,
                'paid_at' => now(),
            ]);

            $this->recordEvent($locked, 'paid', $previous, $locked->status);

            ServiceOrderPaid::dispatch($locked);

            return $locked->fresh();
        });
    }

    public function markFailed(ServiceOrder $serviceOrder): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder): ServiceOrder {
            $locked = ServiceOrder::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->isTerminal()) {
                return $locked;
            }

            $previous = $locked->status;
            $locked->update([
                'status' => ServiceOrder::STATUS_PAYMENT_FAILED,
                'cancelled_at' => now(),
            ]);

            $this->recordEvent($locked, 'payment_failed', $previous, $locked->status);

            ServiceOrderFailed::dispatch($locked);

            return $locked->fresh();
        });
    }

    public function markRefunded(ServiceOrder $serviceOrder): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder): ServiceOrder {
            $locked = ServiceOrder::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ServiceOrder::STATUS_REFUNDED) {
                return $locked;
            }

            $previous = $locked->status;
            $locked->update(['status' => ServiceOrder::STATUS_REFUNDED]);

            $this->recordEvent($locked, 'refunded', $previous, $locked->status);

            ServiceOrderRefunded::dispatch($locked);

            return $locked->fresh();
        });
    }

    public function markCancelled(ServiceOrder $serviceOrder): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder): ServiceOrder {
            $locked = ServiceOrder::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->isTerminal()) {
                return $locked;
            }

            $previous = $locked->status;
            $locked->update([
                'status' => ServiceOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

            $this->recordEvent($locked, 'cancelled', $previous, $locked->status);

            return $locked->fresh();
        });
    }

    public function markCompleted(ServiceOrder $serviceOrder): ServiceOrder
    {
        return DB::transaction(function () use ($serviceOrder): ServiceOrder {
            $locked = ServiceOrder::query()->whereKey($serviceOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ServiceOrder::STATUS_COMPLETED) {
                return $locked;
            }

            $previous = $locked->status;
            $locked->update([
                'status' => ServiceOrder::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            $this->recordEvent($locked, 'completed', $previous, $locked->status);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(
        ServiceOrder $serviceOrder,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?User $actor = null,
        array $payload = [],
    ): ServiceOrderEvent {
        return ServiceOrderEvent::query()->create([
            'service_order_id' => $serviceOrder->id,
            'event_type' => $eventType,
            'actor_id' => $actor?->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
        ]);
    }
}
