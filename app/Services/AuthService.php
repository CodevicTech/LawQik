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
    public function registerCustomer(array $data, bool $issueToken = true): array
    {
        return $this->register($data, 'customer', $issueToken);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function registerLawyer(array $data, bool $issueToken = true): array
    {
        return $this->register($data, 'lawyer', $issueToken);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    private function register(array $data, string $roleName, bool $issueToken = true): array
    {
        return DB::transaction(function () use ($data, $roleName, $issueToken): array {
            $user = User::query()->create([
                'account_type' => $roleName,
                'name' => $data['name'],
                'username' => $data['username'] ?? null,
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
                    'practice_courts' => $data['practice_courts'] ?? [],
                    'high_court' => in_array('high', $data['practice_courts'] ?? [], true) ? ($data['high_court'] ?? null) : null,
                    'court_district_id' => in_array('district', $data['practice_courts'] ?? [], true) ? ($data['court_district_id'] ?? null) : null,
                    'verification_status' => 'draft',
                    'offered_service_ids' => array_values(array_map(
                        fn ($type) => 'disabled:'.CatalogService::documentPreference($type['name'], (int) $type['subcategory_id']),
                        app(CatalogService::class)->documentTypes()
                    )),
                    'is_active' => false,
                ]);
            }

            $token = $issueToken ? $user->createToken('api', [$roleName])->plainTextToken : '';

            return ['user' => $user->fresh(), 'token' => $token];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function login(array $data): array
    {
        $user = $this->authenticate($data);
        if (isset($data['expected_account_type']) && $user->account_type !== $data['expected_account_type']) {
            throw ApiException::forbidden('This account cannot sign in through this portal.');
        }
        $abilities = $user->roles()->pluck('name')->all();
        $token = $user->createToken('api', $abilities)->plainTextToken;

        return ['user' => $user->fresh(), 'token' => $token];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function authenticate(array $data, ?string $accountType = null): User
    {
        $identity = $data['identifier'] ?? $data['email'] ?? $data['phone_e164'] ?? '';
        $user = $this->findByIdentifier($identity, $accountType);

        if ($user === null) {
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

        return $user;
    }

    public function findByIdentifier(string $identifier, ?string $accountType = null): ?User
    {
        $rawIdentity = trim($identifier);
        $identity = strtolower($rawIdentity);
        $query = User::query()->when($accountType, fn ($query) => $query->where('account_type', $accountType));
        if (str_contains($identity, '@')) {
            $exact = (clone $query)->where('email', $rawIdentity)->first();
            if ($exact !== null) {
                return $exact;
            }
            $matches = $query->whereRaw('lower(email) = ?', [$identity])->limit(2)->get();

            return $matches->count() === 1 ? $matches->first() : null;
        }
        $phone = preg_replace('/[\s()-]/', '', $identity);
        if (preg_match('/^\d{10}$/', $phone)) {
            $phone = '+91'.$phone;
        }
        if (preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
            return $query->where('phone_e164', $phone)->first();
        }

        return preg_match('/^[a-z][a-z0-9._]{2,29}$/', $identity)
            ? $query->where('username', $identity)->first()
            : null;
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
