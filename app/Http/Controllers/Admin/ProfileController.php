<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProfileRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.profile.edit', [
            'user' => $request->user()->load('roles'),
        ]);
    }

    public function update(UpdateProfileRequest $request, AuditService $auditService): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $emailChanged = array_key_exists('email', $data)
            && strcasecmp((string) $data['email'], (string) $user->email) !== 0;
        $passwordChanged = ! empty($data['password']);

        if (($emailChanged || $passwordChanged)
            && ! Hash::check((string) ($data['current_password'] ?? ''), $user->getAuthPassword())) {
            throw ValidationException::withMessages([
                'current_password' => 'Enter your current password to change your email or password.',
            ]);
        }

        $before = $user->only(['name', 'email', 'phone_e164', 'preferred_language', 'timezone']);

        DB::transaction(function () use ($user, $data, $emailChanged, $passwordChanged): void {
            $attributes = [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone_e164' => $data['phone_e164'] ?? null,
                'preferred_language' => $data['preferred_language'] ?? $user->preferred_language,
                'timezone' => $data['timezone'] ?? $user->timezone,
            ];

            if ($emailChanged) {
                $attributes['email_verified_at'] = null;
            }

            if ($passwordChanged) {
                $attributes['password'] = $data['password'];
                $attributes['failed_login_attempts'] = 0;
                $attributes['locked_until'] = null;
            }

            $user->update($attributes);
        });

        $user->refresh();

        $after = $user->only(['name', 'email', 'phone_e164', 'preferred_language', 'timezone']);
        $after['email_verified_at'] = $user->email_verified_at?->toIso8601String();
        $after['password_changed'] = $passwordChanged;

        $auditService->record('profile.updated', User::class, $user->id, $before, $after, $user);

        if ($passwordChanged) {
            $request->session()->regenerate();
        }

        return redirect()
            ->route('admin.profile.edit')
            ->with('success', 'Profile updated successfully.');
    }
}
