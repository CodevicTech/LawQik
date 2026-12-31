@extends('layouts.admin')

@section('title', 'My profile')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">My profile</h1>
        <p class="page-subtitle mb-0">Update the details used to sign in to the admin console.</p>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="admin-card p-4">
                <form method="POST" action="{{ route('admin.profile.update') }}">
                    @csrf
                    @method('PUT')

                    <h2 class="h6 mb-3">Account details</h2>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="name">Full name</label>
                            <input class="form-control" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="150" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Email address</label>
                            <input class="form-control" type="email" id="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" required>
                            <div class="form-text">Changing your email requires your current password.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="phone_e164">Phone (E.164)</label>
                            <input class="form-control" id="phone_e164" name="phone_e164" value="{{ old('phone_e164', $user->phone_e164) }}" placeholder="+919876543210">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="preferred_language">Language</label>
                            <select class="form-select" id="preferred_language" name="preferred_language">
                                <option value="en" @selected(old('preferred_language', $user->preferred_language) === 'en')>English</option>
                                <option value="hi" @selected(old('preferred_language', $user->preferred_language) === 'hi')>Hindi</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="timezone">Timezone</label>
                            <input class="form-control" id="timezone" name="timezone" value="{{ old('timezone', $user->timezone ?? 'UTC') }}" maxlength="100">
                        </div>
                    </div>

                    <hr class="my-4">

                    <h2 class="h6 mb-3">Change password</h2>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="current_password">Current password</label>
                            <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="password">New password</label>
                            <input class="form-control" type="password" id="password" name="password" autocomplete="new-password">
                            <div class="form-text">Leave blank to keep the current password.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="password_confirmation">Confirm new password</label>
                            <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button class="btn btn-gold" type="submit">Save profile</button>
                        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-navy">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="admin-avatar">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    <div>
                        <strong class="d-block">{{ $user->name }}</strong>
                        <small class="text-muted">{{ $user->email }}</small>
                    </div>
                </div>

                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted">Role</dt>
                    <dd class="col-7">{{ $user->roles->pluck('name')->map(fn ($role) => ucfirst($role))->join(', ') ?: 'Admin' }}</dd>

                    <dt class="col-5 text-muted">Status</dt>
                    <dd class="col-7">{{ ucfirst($user->status) }}</dd>

                    <dt class="col-5 text-muted">Member since</dt>
                    <dd class="col-7">{{ $user->created_at?->format('d M Y') ?? '—' }}</dd>

                    <dt class="col-5 text-muted">Last login</dt>
                    <dd class="col-7">{{ $user->last_login_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</dd>
                </dl>
            </div>
        </div>
    </div>
@endsection
