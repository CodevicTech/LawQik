<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\LawyerPriceChangeRequest;
use App\Models\LawyerProfile;
use App\Models\PriceRule;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LawyerPriceApprovalService
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
        private readonly PricingFloorService $pricingFloorService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function pricingOverview(User $lawyer): array
    {
        $profile = $lawyer->lawyerProfile()->firstOrFail();

        $approved = PriceRule::query()
            ->with('consultationType')
            ->where('scope_type', 'lawyer')
            ->where('scope_id', $profile->id)
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->orderBy('consultation_type_id')
            ->orderBy('duration_minutes')
            ->get()
            ->map(fn (PriceRule $rule): array => [
                'consultation_type_code' => $rule->consultationType?->code,
                'duration_minutes' => (int) $rule->duration_minutes,
                'amount_minor' => (int) $rule->amount_minor,
                'currency' => (string) $rule->currency,
                'status' => 'approved',
            ])
            ->all();

        $requests = LawyerPriceChangeRequest::query()
            ->with('consultationType')
            ->where('lawyer_profile_id', $profile->id)
            ->latest()
            ->limit(20)
            ->get();

        return [
            'approved_prices' => $approved,
            'pending_requests' => $requests->map(fn (LawyerPriceChangeRequest $priceRequest): array => $this->payload($priceRequest))->all(),
            'minimum_chat_amount_minor' => $this->pricingFloorService->minimumMinor(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(User $lawyer, array $data): LawyerPriceChangeRequest
    {
        $profile = $lawyer->lawyerProfile()->firstOrFail();
        $type = ConsultationType::query()->where('code', (string) $data['consultation_type_code'])->where('is_active', true)->firstOrFail();
        $duration = (int) $data['duration_minutes'];
        $amountMinor = (int) $data['requested_amount_minor'];

        if (! ConsultationPackage::isAllowedDuration($duration)) {
            throw ApiException::validation('Consultations are only available in 15, 30 or 45 minute sessions.', [
                'duration_minutes' => ['The duration must be 15, 30 or 45 minutes.'],
            ]);
        }

        if ($amountMinor <= 0) {
            throw ApiException::validation('A positive price is required.', [
                'requested_amount_minor' => ['The requested price must be greater than zero.'],
            ]);
        }

        if ($type->code === 'chat') {
            $this->pricingFloorService->assertAtLeast($amountMinor, 'requested_amount_minor');
        }

        $duplicate = LawyerPriceChangeRequest::query()
            ->where('lawyer_profile_id', $profile->id)
            ->where('consultation_type_id', $type->id)
            ->where('duration_minutes', $duration)
            ->where('status', LawyerPriceChangeRequest::STATUS_REQUESTED)
            ->exists();

        if ($duplicate) {
            throw ApiException::conflict('A price change request is already pending for this session.', 'PRICE_REQUEST_PENDING');
        }

        $currentAmountMinor = $this->currentAmountMinor($profile, $type, $duration);
        $notes = isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== ''
            ? trim($data['notes'])
            : null;

        $priceRequest = DB::transaction(function () use ($profile, $type, $duration, $amountMinor, $currentAmountMinor, $notes, $lawyer): LawyerPriceChangeRequest {
            $priceRequest = LawyerPriceChangeRequest::query()->create([
                'lawyer_profile_id' => $profile->id,
                'consultation_type_id' => $type->id,
                'duration_minutes' => $duration,
                'current_amount_minor' => $currentAmountMinor,
                'requested_amount_minor' => $amountMinor,
                'currency' => 'INR',
                'status' => LawyerPriceChangeRequest::STATUS_REQUESTED,
                'lawyer_notes' => $notes,
            ]);

            $this->auditService->record(
                'lawyer_price.requested',
                LawyerPriceChangeRequest::class,
                $priceRequest->id,
                null,
                $this->payload($priceRequest),
                $lawyer,
            );

            $adminRoleId = Role::query()->where('name', 'admin')->value('id');
            if ($adminRoleId !== null) {
                User::query()
                    ->whereHas('roles', fn ($query) => $query->where('roles.id', $adminRoleId))
                    ->each(function (User $admin) use ($priceRequest, $profile, $type): void {
                        $this->notificationService->notify(
                            $admin,
                            'lawyer_price.requested',
                            'Lawyer price change requested',
                            $profile->display_name.' requested ₹'.number_format($priceRequest->requested_amount_minor / 100, 2).' for a '.$type->name.' '.$priceRequest->duration_minutes.' minute session.',
                            ['lawyer_price_request_public_id' => $priceRequest->public_id],
                        );
                    });
            }

            return $priceRequest;
        });

        return $priceRequest->load('consultationType');
    }

    public function review(User $admin, LawyerPriceChangeRequest $priceRequest, string $decision, ?string $notes): LawyerPriceChangeRequest
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ApiException::badRequest('Unsupported price review decision.');
        }

        if ($priceRequest->status !== LawyerPriceChangeRequest::STATUS_REQUESTED) {
            throw ApiException::conflict('This price request has already been reviewed.', 'PRICE_REQUEST_REVIEWED');
        }

        $type = $priceRequest->consultationType()->firstOrFail();
        if ($decision === 'approve' && $type->code === 'chat') {
            $this->pricingFloorService->assertAtLeast((int) $priceRequest->requested_amount_minor, 'requested_amount_minor');
        }

        $before = $this->payload($priceRequest);
        $status = $decision === 'approve'
            ? LawyerPriceChangeRequest::STATUS_APPROVED
            : LawyerPriceChangeRequest::STATUS_REJECTED;

        DB::transaction(function () use ($admin, $priceRequest, $decision, $notes, $status, $before, $type): void {
            $priceRequest->update([
                'status' => $status,
                'admin_notes' => $notes,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            if ($decision === 'approve') {
                $this->applyApprovedPrice($priceRequest, $type, $admin);
            }

            $after = $this->payload($priceRequest->fresh()->load('consultationType'));
            $this->auditService->record(
                'lawyer_price.'.$decision,
                LawyerPriceChangeRequest::class,
                $priceRequest->id,
                $before,
                $after,
                $admin,
            );

            $profile = $priceRequest->lawyerProfile()->firstOrFail();
            $title = $decision === 'approve' ? 'Consulting price approved' : 'Consulting price rejected';
            $body = $decision === 'approve'
                ? 'Your requested price of ₹'.number_format($priceRequest->requested_amount_minor / 100, 2).' for '.$type->name.' is now active.'
                : 'Your requested price for '.$type->name.' was not approved. '.($notes ?? '');

            $this->notificationService->notify(
                $profile->user,
                'lawyer_price.'.$decision,
                $title,
                trim($body),
                ['lawyer_price_request_public_id' => $priceRequest->public_id],
            );
        });

        return $priceRequest->fresh()->load('consultationType');
    }

    private function applyApprovedPrice(LawyerPriceChangeRequest $priceRequest, ConsultationType $type, User $admin): void
    {
        $rule = PriceRule::query()
            ->where('scope_type', 'lawyer')
            ->where('scope_id', $priceRequest->lawyer_profile_id)
            ->where('consultation_type_id', $type->id)
            ->where('duration_minutes', $priceRequest->duration_minutes)
            ->where('is_active', true)
            ->first();

        $attributes = [
            'amount_minor' => (int) $priceRequest->requested_amount_minor,
            'currency' => (string) $priceRequest->currency,
            'is_active' => true,
        ];

        if ($rule !== null) {
            $rule->update($attributes);

            return;
        }

        PriceRule::query()->create(array_merge($attributes, [
            'scope_type' => 'lawyer',
            'scope_id' => $priceRequest->lawyer_profile_id,
            'consultation_type_id' => $type->id,
            'duration_minutes' => $priceRequest->duration_minutes,
            'effective_from' => now(),
            'created_by' => $admin->id,
        ]));
    }

    private function currentAmountMinor(LawyerProfile $profile, ConsultationType $type, int $duration): ?int
    {
        $rule = PriceRule::query()
            ->where('is_active', true)
            ->where('consultation_type_id', $type->id)
            ->where('duration_minutes', $duration)
            ->where(function ($query) use ($profile): void {
                $query->where('scope_type', 'global')
                    ->orWhere(fn ($q) => $q->where('scope_type', 'lawyer')->where('scope_id', $profile->id));
            })
            ->orderByRaw("CASE scope_type WHEN 'lawyer' THEN 0 ELSE 1 END")
            ->first();

        if ($rule !== null) {
            return (int) $rule->amount_minor;
        }

        $package = ConsultationPackage::query()
            ->active()
            ->where('consultation_type_id', $type->id)
            ->where('duration_minutes', $duration)
            ->first();

        return $package !== null ? (int) $package->price_minor : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LawyerPriceChangeRequest $priceRequest): array
    {
        return [
            'public_id' => $priceRequest->public_id,
            'consultation_type_code' => $priceRequest->consultationType?->code,
            'duration_minutes' => (int) $priceRequest->duration_minutes,
            'current_amount_minor' => $priceRequest->current_amount_minor === null ? null : (int) $priceRequest->current_amount_minor,
            'requested_amount_minor' => (int) $priceRequest->requested_amount_minor,
            'currency' => (string) $priceRequest->currency,
            'status' => (string) $priceRequest->status,
            'lawyer_notes' => $priceRequest->lawyer_notes,
            'admin_notes' => $priceRequest->admin_notes,
            'reviewed_at' => $priceRequest->reviewed_at?->toJSON(),
            'created_at' => $priceRequest->created_at?->toJSON(),
        ];
    }
}
