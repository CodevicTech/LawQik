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
use App\Support\PracticeCourts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminService
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
    ) {}

    /** @param array<string, mixed> $data */
    public function createLawyer(array $data, ?User $actor, bool $demo = false): LawyerProfile
    {
        $user = User::query()->create([
            'account_type' => 'lawyer',
            'name' => $data['display_name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'status' => $demo ? 'suspended' : 'active',
        ]);
        $user->roles()->attach(Role::query()->where('name', 'lawyer')->firstOrFail()->id, [
            'assigned_by' => $actor?->id,
            'assigned_at' => now(),
        ]);
        $lawyer = LawyerProfile::query()->create([
            'user_id' => $user->id,
            'display_name' => $data['display_name'],
            'slug' => Str::limit(Str::slug($data['display_name']), 140, '').'-'.Str::lower($user->public_id),
            'bar_registration_number' => $data['bar_registration_number'] ?? null,
            'experience_years' => $data['experience_years'] ?? 0,
            'bio' => $data['bio'] ?? null,
            'verification_status' => 'draft',
            'is_active' => false,
            'accepts_instant' => ! $demo && (bool) ($data['accepts_instant'] ?? false),
        ]);
        app(LawyerPhoto::class)->replace($user, $data['photo'] ?? null);
        $this->saveExpertise($lawyer, $data);
        $lawyer->update(PracticeCourts::attributes($data));
        $this->auditService->record('lawyer.created', LawyerProfile::class, $lawyer->id, [], ['demo' => $demo], $actor);

        return $lawyer;
    }

    public function saveExpertise(LawyerProfile $lawyer, array $data): void
    {
        if (! isset($data['expertise_present']) && ! isset($data['expertise_ids']) && empty($data['subcategory_id'])) {
            return;
        }
        $ids = array_map('intval', $data['expertise_ids'] ?? (empty($data['subcategory_id']) ? [] : [$data['subcategory_id']]));
        $primary = (int) $lawyer->expertise()->where('is_primary', true)->value('subcategory_id');
        if (! in_array($primary, $ids, true)) {
            $primary = $ids[0] ?? null;
        }
        $lawyer->expertise()->update(['is_primary' => false, 'is_active' => false]);
        foreach ($ids as $id) {
            $lawyer->expertise()->updateOrCreate(['subcategory_id' => $id], ['is_primary' => $id === $primary, 'is_active' => true]);
        }
    }

    public function addDemoLawyers(?User $actor = null): int
    {
        $examples = ['Meera Iyer' => 'Family matters', 'Arjun Nair' => 'Criminal matters', 'Kavita Rao' => 'Civil disputes'];

        return DB::transaction(function () use ($examples, $actor): int {
            $created = 0;
            foreach ($examples as $name => $practice) {
                $email = Str::slug($name).'@lawqik-demo.example';
                if (User::query()->where('email', $email)->exists()) {
                    continue;
                }
                $this->createLawyer([
                    'display_name' => "Demo · $name",
                    'email' => $email,
                    'password' => Str::password(32),
                    'experience_years' => 8,
                    'bio' => "Sample lawyer profile for admin testing. Practice area: $practice.",
                ], $actor, demo: true);
                $created++;
            }

            return $created;
        });
    }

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

        return DB::transaction(function () use ($reviewer, $profile, $decision, $notes, $status): LawyerProfile {
            $profile = LawyerProfile::lockForUpdate()->findOrFail($profile->id);
            $previous = $profile->verification_status;
            $wasActive = $profile->is_active;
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
                'is_active' => $status === 'approved' && ! in_array($profile->user?->status, ['suspended', 'banned'], true),
                'approved_at' => $status === 'approved' ? ($profile->approved_at ?? now()) : null,
            ]);

            $this->auditService->record('verification.'.$decision, LawyerProfile::class, $profile->id,
                ['verification_status' => $previous],
                ['verification_status' => $status],
                $reviewer,
            );

            $this->notificationService->notify(
                $profile->user,
                ! $wasActive && $profile->is_active ? 'verification.activated' : 'verification.'.$decision,
                ! $wasActive && $profile->is_active ? 'Your LawQik profile is active' : 'Verification update',
                ! $wasActive && $profile->is_active ? 'Sign in to manage your services and accept consultations.' : 'Your verification status is now '.$status.'.',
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
            'pending_verifications' => LawyerProfile::query()->whereIn('verification_status', ['draft', 'submitted', 'under_review'])->count(),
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
