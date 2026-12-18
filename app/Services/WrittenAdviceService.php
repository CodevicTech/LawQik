<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\WrittenAdviceMessage;
use App\Models\WrittenAdviceOrder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class WrittenAdviceService
{
    private const SERVICE_TYPE = 'written_advice';

    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly ServiceFeeService $serviceFeeService,
        private readonly ServiceOrderService $serviceOrderService,
        private readonly LedgerService $ledgerService,
        private readonly NotificationService $notificationService,
        private readonly AuditService $auditService,
        private readonly DocumentService $documentService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function quote(int $subcategoryId): array
    {
        $subcategory = ExpertiseSubcategory::query()->findOrFail($subcategoryId);

        $quote = $this->serviceFeeService->quote(
            self::SERVICE_TYPE,
            (int) $subcategory->category_id,
            (int) $subcategory->id,
        );

        return array_merge($quote, [
            'subcategory' => [
                'id' => $subcategory->id,
                'name' => $subcategory->name,
                'category_id' => $subcategory->category_id,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     service_order: ServiceOrder,
     *     written_advice_order: WrittenAdviceOrder,
     *     payment: Payment,
     *     checkout: array<string, mixed>
     * }
     */
    public function createOrder(User $customer, array $data): array
    {
        $subcategory = ExpertiseSubcategory::query()->findOrFail($data['subcategory_id']);

        $this->assertAttachmentOwnedBy($customer, isset($data['attachment_id']) ? (int) $data['attachment_id'] : null);

        $quote = $this->serviceFeeService->quote(
            self::SERVICE_TYPE,
            (int) $subcategory->category_id,
            (int) $subcategory->id,
        );

        return DB::transaction(function () use ($customer, $data, $subcategory, $quote): array {
            $serviceOrder = $this->checkoutService->createServiceOrder(
                $customer,
                self::SERVICE_TYPE,
                [
                    'amount_minor' => $quote['base_minor'],
                    'tax_minor' => $quote['tax_minor'],
                    'discount_minor' => 0,
                    'total_minor' => $quote['total_minor'],
                    'platform_commission_minor' => $quote['platform_commission_minor'],
                    'lawyer_payout_minor' => $quote['lawyer_payout_minor'],
                    'currency' => $quote['currency'],
                    'price_snapshot' => $quote['price_snapshot'],
                    'expires_at' => now()->addHours(24),
                ],
                [
                    'subcategory_id' => $subcategory->id,
                    'category_id' => $subcategory->category_id,
                ],
            );

            $order = WrittenAdviceOrder::query()->create([
                'service_order_id' => $serviceOrder->id,
                'customer_id' => $customer->id,
                'service_fee_id' => $quote['service_fee_id'],
                'category_id' => $subcategory->category_id,
                'subcategory_id' => $subcategory->id,
                'status' => WrittenAdviceOrder::STATUS_PENDING_PAYMENT,
                'language' => $data['language'] ?? 'en',
                'subject' => $data['subject'],
                'question' => $data['question'],
                'followup_limit' => $quote['followup_limit'],
                'price_snapshot' => $quote['price_snapshot'],
            ]);

            $serviceOrder->update(['service_id' => $order->id]);

            $this->createMessage(
                $order,
                $customer,
                'customer',
                'question',
                (string) $data['question'],
                isset($data['attachment_id']) ? (int) $data['attachment_id'] : null,
            );

            $payment = $this->checkoutService->startPayment(
                $customer,
                $serviceOrder,
                isset($data['method']) ? (string) $data['method'] : null,
            );

            return [
                'service_order' => $serviceOrder->fresh(),
                'written_advice_order' => $order->fresh(),
                'payment' => $payment['payment'],
                'checkout' => $payment['checkout'],
            ];
        });
    }

    public function activateAfterPayment(ServiceOrder $serviceOrder): void
    {
        $order = WrittenAdviceOrder::query()
            ->where('service_order_id', $serviceOrder->id)
            ->lockForUpdate()
            ->first();

        if ($order === null || $order->status !== WrittenAdviceOrder::STATUS_PENDING_PAYMENT) {
            return;
        }

        $responseHours = (int) data_get($order->price_snapshot, 'response_deadline_hours', 24);

        $order->update([
            'status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER,
            'response_deadline_at' => now()->addHours($responseHours),
        ]);

        $this->systemMessage($order, 'Your request has been received and is awaiting an advocate.');
        $this->notificationService->notify(
            $order->customer,
            'written_advice.awaiting_lawyer',
            'Request submitted',
            'Your written advice request is awaiting an advocate.',
            ['written_advice_order_public_id' => $order->public_id],
        );
        $this->auditService->record(
            'written_advice.submitted',
            WrittenAdviceOrder::class,
            $order->id,
            ['status' => WrittenAdviceOrder::STATUS_PENDING_PAYMENT],
            ['status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER],
        );
    }

    /**
     * @return LengthAwarePaginator<WrittenAdviceOrder>
     */
    public function listForUser(User $user)
    {
        $query = WrittenAdviceOrder::query()->with(['customer', 'lawyerProfile', 'subcategory', 'serviceOrder']);

        if ($user->hasAnyRole(['admin', 'staff', 'finance'])) {
            // Administrators see the full queue.
        } elseif ($user->hasRole('lawyer')) {
            $profileId = $user->lawyerProfile?->id;
            $query->where(fn ($builder) => $builder
                ->where('lawyer_profile_id', $profileId)
                ->when($user->lawyerProfile?->offers('written_advice') ?? true, fn ($eligible) => $eligible->orWhere(fn ($inner) => $inner
                    ->whereNull('lawyer_profile_id')
                    ->where('status', WrittenAdviceOrder::STATUS_AWAITING_LAWYER))));
        } else {
            $query->where('customer_id', $user->id);
        }

        return $query->latest()->paginate((int) config('api.pagination.default_per_page', 20));
    }

    public function accept(User $lawyer, WrittenAdviceOrder $order, ?string $note = null): WrittenAdviceOrder
    {
        $profile = $this->lawyerProfileFor($lawyer);
        if (! $profile->offers('written_advice')) {
            throw ApiException::forbidden('Enable written advice in your service settings to accept this request.');
        }

        return DB::transaction(function () use ($order, $profile, $note, $lawyer): WrittenAdviceOrder {
            $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WrittenAdviceOrder::STATUS_AWAITING_LAWYER || $locked->lawyer_profile_id !== null) {
                throw ApiException::conflict(
                    'This request is no longer available.',
                    'WRITTEN_ADVICE_ALREADY_ASSIGNED',
                );
            }

            $deliveryHours = (int) data_get($locked->price_snapshot, 'delivery_deadline_hours', 72);

            $locked->update([
                'lawyer_profile_id' => $profile->id,
                'status' => WrittenAdviceOrder::STATUS_ASSIGNED,
                'assigned_at' => now(),
                'delivery_deadline_at' => now()->addHours($deliveryHours),
            ]);

            $this->systemMessage($locked, 'An advocate has accepted your request.');
            $this->notificationService->notify(
                $locked->customer,
                'written_advice.accepted',
                'Advocate assigned',
                'An advocate has accepted your written advice request.',
                ['written_advice_order_public_id' => $locked->public_id],
            );
            $this->auditService->record(
                'written_advice.accepted',
                WrittenAdviceOrder::class,
                $locked->id,
                ['status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER],
                ['status' => WrittenAdviceOrder::STATUS_ASSIGNED, 'note' => $note],
                $lawyer,
            );

            return $locked->fresh();
        });
    }

    public function reject(User $lawyer, WrittenAdviceOrder $order, string $reason): WrittenAdviceOrder
    {
        $this->lawyerProfileFor($lawyer);

        if ($order->status !== WrittenAdviceOrder::STATUS_AWAITING_LAWYER || $order->lawyer_profile_id !== null) {
            throw ApiException::conflict('This request can no longer be declined.', 'WRITTEN_ADVICE_NOT_AVAILABLE');
        }

        $this->systemMessage($order, 'An advocate declined this request. It remains open for others.');
        $this->auditService->record(
            'written_advice.rejected_by_lawyer',
            WrittenAdviceOrder::class,
            $order->id,
            null,
            ['reason' => $reason],
            $lawyer,
        );

        return $order->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sendMessage(User $actor, WrittenAdviceOrder $order, array $data): WrittenAdviceMessage
    {
        $role = $this->participantRole($actor, $order);

        if ($role === null) {
            throw ApiException::forbidden();
        }

        if (in_array($order->status, [
            WrittenAdviceOrder::STATUS_CANCELLED,
            WrittenAdviceOrder::STATUS_REFUNDED,
            WrittenAdviceOrder::STATUS_REJECTED,
            WrittenAdviceOrder::STATUS_EXPIRED,
        ], true)) {
            throw ApiException::conflict('This written advice request is closed.', 'WRITTEN_ADVICE_CLOSED');
        }

        if ($role === 'lawyer' && $order->status === WrittenAdviceOrder::STATUS_AWAITING_LAWYER) {
            throw ApiException::forbidden('Accept the request before messaging the customer.');
        }

        $this->assertAttachmentOwnedBy($actor, isset($data['attachment_id']) ? (int) $data['attachment_id'] : null);

        $kind = match ($role) {
            'customer' => $order->deliverable_attachment_id !== null ? 'follow_up' : 'question',
            'lawyer' => 'answer',
            default => 'system',
        };

        return DB::transaction(function () use ($actor, $order, $data, $role, $kind): WrittenAdviceMessage {
            if ($kind === 'follow_up') {
                $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($locked->followups_used >= $locked->followup_limit) {
                    throw ApiException::conflict(
                        'The follow-up limit for this advice has been reached.',
                        'FOLLOWUP_LIMIT_REACHED',
                    );
                }

                $locked->increment('followups_used');
                $order = $locked;
            }

            $message = $this->createMessage(
                $order,
                $actor,
                $role,
                $kind,
                isset($data['body']) ? (string) $data['body'] : null,
                isset($data['attachment_id']) ? (int) $data['attachment_id'] : null,
            );

            $this->notifyCounterpart($order, $actor, $message);

            return $message;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{order: WrittenAdviceOrder, attachment: Attachment}
     */
    public function uploadDeliverable(
        User $lawyer,
        WrittenAdviceOrder $order,
        UploadedFile $file,
        array $data = [],
    ): array {
        $profile = $this->lawyerProfileFor($lawyer);

        if ($order->lawyer_profile_id !== $profile->id) {
            throw ApiException::forbidden('Only the assigned advocate may deliver this advice.');
        }

        if (! in_array($order->status, [
            WrittenAdviceOrder::STATUS_ASSIGNED,
            WrittenAdviceOrder::STATUS_IN_PROGRESS,
            WrittenAdviceOrder::STATUS_DELIVERED,
        ], true)) {
            throw ApiException::conflict('This request cannot be delivered in its current state.', 'WRITTEN_ADVICE_NOT_DELIVERABLE');
        }

        $attachment = $this->documentService->upload($lawyer, $file, 'written_advice_deliverable', [
            'attachable_type' => WrittenAdviceOrder::class,
            'attachable_id' => $order->id,
        ]);

        $updated = DB::transaction(function () use ($order, $attachment, $lawyer, $data): WrittenAdviceOrder {
            $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'status' => WrittenAdviceOrder::STATUS_DELIVERED,
                'deliverable_attachment_id' => $attachment->id,
                'delivered_at' => $locked->delivered_at ?? now(),
            ]);

            $this->createMessage(
                $locked,
                $lawyer,
                'lawyer',
                'deliverable',
                isset($data['note']) ? (string) $data['note'] : 'Written advice delivered.',
                $attachment->id,
            );

            $this->notificationService->notify(
                $locked->customer,
                'written_advice.delivered',
                'Advice delivered',
                'Your written advice has been delivered.',
                ['written_advice_order_public_id' => $locked->public_id],
            );
            $this->auditService->record(
                'written_advice.delivered',
                WrittenAdviceOrder::class,
                $locked->id,
                ['status' => $order->status],
                ['status' => WrittenAdviceOrder::STATUS_DELIVERED, 'attachment_public_id' => $attachment->public_id],
                $lawyer,
            );

            return $locked->fresh();
        });

        return ['order' => $updated, 'attachment' => $attachment];
    }

    public function complete(User $actor, WrittenAdviceOrder $order): WrittenAdviceOrder
    {
        $isCustomer = $order->customer_id === $actor->id;
        $isAssigned = $order->lawyerProfile?->user_id === $actor->id;
        $isStaff = $actor->hasAnyRole(['admin', 'staff']);

        if (! $isCustomer && ! $isAssigned && ! $isStaff) {
            throw ApiException::forbidden();
        }

        return DB::transaction(function () use ($order, $actor): WrittenAdviceOrder {
            $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WrittenAdviceOrder::STATUS_COMPLETED) {
                return $locked;
            }

            if ($locked->deliverable_attachment_id === null) {
                throw ApiException::conflict('Advice must be delivered before it can be completed.', 'WRITTEN_ADVICE_NOT_DELIVERED');
            }

            if (! in_array($locked->status, [
                WrittenAdviceOrder::STATUS_DELIVERED,
                WrittenAdviceOrder::STATUS_IN_PROGRESS,
                WrittenAdviceOrder::STATUS_DISPUTED,
            ], true)) {
                throw ApiException::conflict('This request cannot be completed in its current state.', 'WRITTEN_ADVICE_NOT_COMPLETABLE');
            }

            $locked->update([
                'status' => WrittenAdviceOrder::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            $serviceOrder = $locked->serviceOrder;

            if ($serviceOrder !== null && $serviceOrder->status !== ServiceOrder::STATUS_COMPLETED) {
                $this->serviceOrderService->markCompleted($serviceOrder);

                if ($locked->lawyer_profile_id !== null) {
                    $this->ledgerService->creditLawyerForServiceOrder(
                        $serviceOrder,
                        $locked->lawyer_profile_id,
                        (int) $serviceOrder->lawyer_payout_minor,
                    );
                }
            }

            $this->systemMessage($locked, 'This written advice request has been completed.');

            $this->notificationService->notify(
                $locked->customer,
                'written_advice.completed',
                'Advice completed',
                'Your written advice request has been completed.',
                ['written_advice_order_public_id' => $locked->public_id],
            );

            $lawyerUser = $locked->lawyerProfile?->user;

            if ($lawyerUser !== null) {
                $this->notificationService->notify(
                    $lawyerUser,
                    'written_advice.completed',
                    'Advice completed',
                    'A written advice request you handled has been completed.',
                    ['written_advice_order_public_id' => $locked->public_id],
                );
            }

            $this->auditService->record(
                'written_advice.completed',
                WrittenAdviceOrder::class,
                $locked->id,
                ['status' => $order->status],
                ['status' => WrittenAdviceOrder::STATUS_COMPLETED],
                $actor,
            );

            return $locked->fresh();
        });
    }

    public function cancel(User $actor, WrittenAdviceOrder $order, string $reason): WrittenAdviceOrder
    {
        $isCustomer = $order->customer_id === $actor->id;
        $isStaff = $actor->hasAnyRole(['admin', 'staff']);

        if (! $isCustomer && ! $isStaff) {
            throw ApiException::forbidden();
        }

        if (in_array($order->status, [
            WrittenAdviceOrder::STATUS_COMPLETED,
            WrittenAdviceOrder::STATUS_CANCELLED,
            WrittenAdviceOrder::STATUS_REFUNDED,
            WrittenAdviceOrder::STATUS_REJECTED,
            WrittenAdviceOrder::STATUS_EXPIRED,
        ], true)) {
            throw ApiException::conflict('This request cannot be cancelled.', 'WRITTEN_ADVICE_NOT_CANCELLABLE');
        }

        return DB::transaction(function () use ($order, $actor, $reason): WrittenAdviceOrder {
            $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->isTerminal()) {
                return $locked;
            }

            $refunded = $this->refundIfPaid($locked, 'written_advice_cancelled', $actor);

            if ($refunded) {
                $locked->update([
                    'cancelled_at' => now(),
                    'cancellation_reason' => $reason,
                ]);
                $this->systemMessage($locked, 'This written advice request was cancelled and refunded.');
            } else {
                $locked->update([
                    'status' => WrittenAdviceOrder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $reason,
                ]);

                if ($locked->serviceOrder !== null) {
                    $this->serviceOrderService->markCancelled($locked->serviceOrder);
                }

                $this->systemMessage($locked, 'This written advice request was cancelled.');
            }

            $final = $locked->fresh();

            $this->auditService->record(
                'written_advice.cancelled',
                WrittenAdviceOrder::class,
                $locked->id,
                ['status' => $order->status],
                ['status' => $final->status, 'reason' => $reason],
                $actor,
            );

            return $final;
        });
    }

    public function expireDueOrders(int $limit = 100): int
    {
        $orders = WrittenAdviceOrder::query()
            ->where('status', WrittenAdviceOrder::STATUS_AWAITING_LAWYER)
            ->whereNotNull('response_deadline_at')
            ->where('response_deadline_at', '<', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $expired = 0;

        foreach ($orders as $order) {
            DB::transaction(function () use ($order, &$expired): void {
                $locked = WrittenAdviceOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== WrittenAdviceOrder::STATUS_AWAITING_LAWYER) {
                    return;
                }

                $refunded = $this->refundIfPaid($locked, 'written_advice_expired', null);

                $locked->update([
                    'status' => $refunded ? WrittenAdviceOrder::STATUS_REFUNDED : WrittenAdviceOrder::STATUS_EXPIRED,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'no_lawyer_response',
                ]);

                if (! $refunded && $locked->serviceOrder !== null) {
                    $this->serviceOrderService->markCancelled($locked->serviceOrder);
                }

                $this->systemMessage($locked, 'No advocate responded before the deadline. The request has expired.');
                $this->notificationService->notify(
                    $locked->customer,
                    'written_advice.expired',
                    'Request expired',
                    'No advocate responded to your written advice request in time.',
                    ['written_advice_order_public_id' => $locked->public_id],
                );

                $expired++;
            });
        }

        return $expired;
    }

    /**
     * @return array<int, array{attachment: Attachment, signed_url: string}>
     */
    public function attachments(WrittenAdviceOrder $order): array
    {
        $ids = WrittenAdviceMessage::query()
            ->where('written_advice_order_id', $order->id)
            ->whereNotNull('attachment_id')
            ->pluck('attachment_id')
            ->push($order->deliverable_attachment_id)
            ->filter()
            ->unique()
            ->values();

        return Attachment::query()
            ->whereIn('id', $ids)
            ->get()
            ->map(fn (Attachment $attachment): array => [
                'attachment' => $attachment,
                'signed_url' => $this->documentService->signedUrl($attachment),
            ])
            ->all();
    }

    private function assertAttachmentOwnedBy(User $actor, ?int $attachmentId): void
    {
        if ($attachmentId === null) {
            return;
        }

        $attachment = Attachment::query()->findOrFail($attachmentId);

        if ($attachment->uploaded_by !== $actor->id && ! $actor->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden('You may only attach your own files.');
        }
    }

    private function refundIfPaid(WrittenAdviceOrder $order, string $reason, ?User $actor): bool
    {
        $serviceOrder = $order->serviceOrder;

        if ($serviceOrder === null || ! in_array($serviceOrder->status, [
            ServiceOrder::STATUS_PAID,
            ServiceOrder::STATUS_IN_PROGRESS,
            ServiceOrder::STATUS_DELIVERED,
        ], true)) {
            return false;
        }

        $payment = Payment::query()
            ->where('service_order_id', $serviceOrder->id)
            ->where('status', 'captured')
            ->latest('id')
            ->first();

        if ($payment === null) {
            return false;
        }

        $activeRefunds = Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', ['requested', 'approved', 'processing', 'completed']);

        if ((clone $activeRefunds)->exists()) {
            return false;
        }

        $alreadyRefunded = (int) (clone $activeRefunds)->sum('amount_minor');
        $amount = (int) $payment->total_minor - $alreadyRefunded;

        if ($amount <= 0) {
            return false;
        }

        app(PaymentService::class)->refund($payment, $amount, $reason, $actor);

        return true;
    }

    private function lawyerProfileFor(User $lawyer): LawyerProfile
    {
        $profile = $lawyer->lawyerProfile;

        if ($profile === null) {
            throw ApiException::forbidden('A lawyer profile is required.');
        }

        if ($profile->verification_status !== 'approved' || ! $profile->is_active) {
            throw ApiException::forbidden('Only approved and active advocates may respond to written advice requests.');
        }

        return $profile;
    }

    private function participantRole(User $user, WrittenAdviceOrder $order): ?string
    {
        if ($order->customer_id === $user->id) {
            return 'customer';
        }

        if ($order->lawyerProfile?->user_id === $user->id) {
            return 'lawyer';
        }

        if ($user->hasAnyRole(['admin', 'staff'])) {
            return 'admin';
        }

        return null;
    }

    private function notifyCounterpart(WrittenAdviceOrder $order, User $sender, WrittenAdviceMessage $message): void
    {
        if ($order->customer_id === $sender->id) {
            $lawyerUser = $order->lawyerProfile?->user;

            if ($lawyerUser !== null) {
                $this->notificationService->notify(
                    $lawyerUser,
                    'written_advice.message',
                    'New message',
                    'You have a new message on a written advice request.',
                    ['written_advice_order_public_id' => $order->public_id, 'message_public_id' => $message->public_id],
                );
            }

            return;
        }

        $this->notificationService->notify(
            $order->customer,
            'written_advice.message',
            'New message',
            'You have a new message on your written advice request.',
            ['written_advice_order_public_id' => $order->public_id, 'message_public_id' => $message->public_id],
        );
    }

    private function systemMessage(WrittenAdviceOrder $order, string $body): WrittenAdviceMessage
    {
        return $this->createMessage($order, null, 'system', 'system', $body);
    }

    private function createMessage(
        WrittenAdviceOrder $order,
        ?User $sender,
        string $senderRole,
        string $kind,
        ?string $body,
        ?int $attachmentId = null,
    ): WrittenAdviceMessage {
        return WrittenAdviceMessage::query()->create([
            'written_advice_order_id' => $order->id,
            'sender_id' => $sender?->id,
            'sender_role' => $senderRole,
            'kind' => $kind,
            'body' => $body,
            'attachment_id' => $attachmentId,
        ]);
    }
}
