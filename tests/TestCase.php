<?php

namespace Tests;

use App\Models\CustomerProfile;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerExpertise;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, string>  $roles
     */
    protected function userWithRoles(array $roles = ['customer'], array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        foreach ($roles as $role) {
            $roleModel = Role::query()->where('name', $role)->firstOrFail();
            $user->roles()->syncWithoutDetaching([$roleModel->id]);
        }

        if (in_array('customer', $roles, true) && $user->customerProfile === null) {
            CustomerProfile::query()->create(['user_id' => $user->id]);
        }

        return $user->fresh()->load('roles');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function lawyerProfile(User $user, array $attributes = []): LawyerProfile
    {
        $displayName = (string) ($attributes['display_name'] ?? $user->name);

        return LawyerProfile::query()->create(array_merge([
            'user_id' => $user->id,
            'display_name' => $displayName,
            'slug' => Str::slug($displayName).'-'.Str::lower(Str::random(6)),
            'verification_status' => 'approved',
            'is_active' => true,
            'accepts_instant' => true,
        ], $attributes));
    }

    protected function onlinePresence(LawyerProfile $profile): LawyerPresence
    {
        return LawyerPresence::query()->create([
            'lawyer_profile_id' => $profile->id,
            'status' => 'online',
            'current_load' => 0,
            'max_concurrent' => 3,
            'auto_assign_enabled' => true,
            'last_seen_at' => now(),
        ]);
    }

    protected function expertiseFor(LawyerProfile $profile): ExpertiseSubcategory
    {
        $subcategory = ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail();

        LawyerExpertise::query()->create([
            'lawyer_profile_id' => $profile->id,
            'subcategory_id' => $subcategory->id,
            'proficiency_level' => 'expert',
            'experience_years' => 5,
            'is_primary' => true,
        ]);

        return $subcategory;
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyHeader(): array
    {
        return ['Idempotency-Key' => (string) Str::ulid()];
    }
}
