<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CustomerProfile;
use App\Models\LawyerProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function registerCustomer(array $data): array
    {
        return $this->register($data, 'customer');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function registerLawyer(array $data): array
    {
        return $this->register($data, 'lawyer');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    private function register(array $data, string $roleName): array
    {
        return DB::transaction(function () use ($data, $roleName): array {
            $user = User::query()->create([
                'account_type' => $roleName,
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_e164' => $data['phone_e164'] ?? null,
                'password' => $data['password'],
                'status' => 'pending',
                'preferred_language' => $data['preferred_language'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'UTC',
            ]);

            $role = Role::query()->where('name', $roleName)->firstOrFail();
            $user->roles()->attach($role->id, ['assigned_at' => now()]);

            if ($roleName === 'customer') {
                CustomerProfile::query()->create([
                    'user_id' => $user->id,
                    'date_of_birth' => $data['date_of_birth'] ?? null,
                    'gender' => $data['gender'] ?? null,
                    'address' => $data['address'] ?? null,
                ]);
            } else {
                LawyerProfile::query()->create([
                    'user_id' => $user->id,
                    'display_name' => $data['display_name'] ?? $user->name,
                    'slug' => Str::slug($data['display_name'] ?? $user->name).'-'.Str::lower(Str::substr($user->public_id, -6)),
                    'bar_registration_number' => $data['bar_registration_number'] ?? null,
                    'bar_council' => $data['bar_council'] ?? null,
                    'enrollment_year' => $data['enrollment_year'] ?? null,
                    'experience_years' => $data['experience_years'] ?? 0,
                    'bio' => $data['bio'] ?? null,
                    'verification_status' => 'draft',
                    'is_active' => false,
                ]);
            }

            $token = $user->createToken('api', [$roleName])->plainTextToken;

            return ['user' => $user->fresh(), 'token' => $token];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function login(array $data): array
    {
        $identity = $data['email'] ?? $data['phone_e164'] ?? null;

        $user = User::query()
            ->when(isset($data['email']), fn ($query) => $query->where('email', $data['email']))
            ->when(isset($data['phone_e164']), fn ($query) => $query->where('phone_e164', $data['phone_e164']))
            ->first();

        if ($user === null || $identity === null) {
            throw ApiException::unauthorized('Invalid credentials.');
        }

        if ($user->locked_until?->isFuture()) {
            throw ApiException::unauthorized('Account is temporarily locked. Please try again later.');
        }

        if (! Hash::check($data['password'], $user->getAuthPassword())) {
            $attempts = $user->failed_login_attempts + 1;
            $user->update([
                'failed_login_attempts' => $attempts,
                'locked_until' => $attempts >= 5 ? now()->addMinutes(15) : null,
            ]);

            throw ApiException::unauthorized('Invalid credentials.');
        }

        if (in_array($user->status, ['suspended', 'banned'], true)) {
            throw ApiException::forbidden('Account is not active.');
        }

        $user->update([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ]);

        $abilities = $user->roles()->pluck('name')->all();
        $token = $user->createToken('api', $abilities)->plainTextToken;

        return ['user' => $user->fresh(), 'token' => $token];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
