<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\ConsultationReview;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VerificationReview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminService
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
    ) {}

    public function reviewVerification(User $reviewer, LawyerProfile $profile, string $decision, ?string $notes): LawyerProfile
    {
        $status = match ($decision) {
            'approve' => 'approved',
            'reject' => 'rejected',
            'needs_correction' => 'needs_correction',
            'suspend' => 'suspended',
            'restore' => 'approved',
            'revoke' => 'revoked',
            default => throw ApiException::badRequest('Unsupported verification decision.'),
        };

        $previous = $profile->verification_status;

        return DB::transaction(function () use ($reviewer, $profile, $decision, $notes, $status, $previous): LawyerProfile {
            VerificationReview::query()->create([
                'lawyer_profile_id' => $profile->id,
                'reviewer_id' => $reviewer->id,
                'decision' => $decision,
                'previous_status' => $previous,
                'new_status' => $status,
                'notes' => $notes,
                'metadata' => [],
            ]);

            $profile->update([
                'verification_status' => $status,
                'is_active' => in_array($status, ['approved'], true),
                'approved_at' => $status === 'approved' ? ($profile->approved_at ?? now()) : null,
            ]);

            $this->auditService->record('verification.'.$decision, LawyerProfile::class, $profile->id,
                ['verification_status' => $previous],
                ['verification_status' => $status],
                $reviewer,
            );

            $this->notificationService->notify(
                $profile->user,
                'verification.'.$decision,
                'Verification update',
                'Your verification status is now '.$status.'.',
                ['lawyer_profile_id' => $profile->id],
            );

            return $profile->fresh();
        });
    }

    public function setUserStatus(User $actor, User $target, string $status): User
    {
        if (! in_array($status, ['active', 'pending', 'suspended', 'banned'], true)) {
            throw ApiException::badRequest('Unsupported account status.');
        }

        $before = $target->status;
        $target->update(['status' => $status]);

        $this->auditService->record('user.status', User::class, $target->id,
            ['status' => $before], ['status' => $status], $actor);

        return $target->fresh();
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function syncRoles(User $actor, User $target, array $roles): User
    {
        $roleIds = Role::query()->whereIn('name', $roles)->pluck('id')->all();

        if ($roleIds === []) {
            throw ApiException::validation('At least one valid role is required.', ['roles' => ['No valid roles provided.']]);
        }

        $before = $target->roles()->pluck('name')->all();
        $target->roles()->sync($roleIds);

        $this->auditService->record('user.roles', User::class, $target->id,
            ['roles' => $before], ['roles' => $roles], $actor);

        return $target->fresh()->load('roles');
    }

    public function moderateReview(User $actor, ConsultationReview $review, string $decision): ConsultationReview
    {
        $status = $decision === 'hide' ? 'hidden' : 'published';
        $review->update([
            'status' => $status,
            'moderated_by' => $actor->id,
            'moderated_at' => now(),
        ]);

        $this->auditService->record('review.'.$decision, ConsultationReview::class, $review->id,
            ['status' => $review->getOriginal('status')], ['status' => $status], $actor);

        return $review->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        return [
            'users' => User::query()->count(),
            'lawyers' => LawyerProfile::query()->count(),
            'pending_verifications' => LawyerProfile::query()->where('verification_status', 'submitted')->count(),
            'consultations' => Consultation::query()->count(),
            'active_consultations' => Consultation::query()->where('status', 'active')->count(),
            'captured_payments_minor' => (int) Payment::query()->where('status', 'captured')->sum('total_minor'),
        ];
    }

    /**
     * @return Collection<int, SystemSetting>
     */
    public function settings(bool $publicOnly = false)
    {
        return SystemSetting::query()
            ->when($publicOnly, fn ($query) => $query->where('is_public', true))
            ->orderBy('key')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function updateSetting(User $actor, string $key, array $values): SystemSetting
    {
        $setting = SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $values['value'] ?? [],
                'description' => $values['description'] ?? null,
                'is_public' => $values['is_public'] ?? false,
                'updated_by' => $actor->id,
            ],
        );

        $this->auditService->record('setting.updated', SystemSetting::class, null, null, ['key' => $key], $actor);

        return $setting;
    }
}
