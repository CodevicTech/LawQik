@extends('layouts.admin')

@section('title', 'Customer detail')

@section('content')
    @php
        $ist = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' : '—';
        $label = fn ($value) => str($value ?? 'Unknown')->replace('_', ' ')->headline();
        $admin = auth()->user()->hasRole('admin');
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div class="d-flex align-items-center gap-3">
            @include('admin.partials.profile-avatar', ['account' => $customer, 'name' => $customer->name])
            <div>
                <h1 class="page-title h3 mb-1">{{ $customer->name }}</h1>
                <p class="page-subtitle mb-0">{{ $customer->email }} · {{ $customer->public_id }}</p>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-outline-navy"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('admin.customers.index') }}" class="btn btn-light border">Back</a>
        </div>
    </div>

    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Customer activity">
        <a class="btn btn-light border" href="#orders">All orders</a>
        <a class="btn btn-light border" href="#consultations">Paid consultations</a>
        <a class="btn btn-light border" href="#payments">Payments</a>
        @if ($questions !== null)<a class="btn btn-light border" href="#questions">Free questions</a>@endif
    </nav>

    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Account profile</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Status</th><td><span class="badge badge-admin badge-info">{{ ucfirst($customer->status) }}</span></td></tr>
                            <tr><th>Username</th><td>{{ $customer->username ?? '—' }}</td></tr>
                            <tr><th>Joined</th><td>{{ $ist($customer->created_at) }}</td></tr>
                            <tr><th>Last active</th><td>{{ $ist($customer->last_active_at) }}</td></tr>
                            <tr><th>Last login</th><td>{{ $ist($customer->last_login_at) }}</td></tr>
                            <tr><th>Email verified</th><td>{{ $ist($customer->email_verified_at) }}</td></tr>
                            <tr><th>Phone verified</th><td>{{ $ist($customer->phone_verified_at) }}</td></tr>
                            <tr><th class="text-muted">Phone</th><td>{{ $customer->phone_e164 ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Roles</th><td>{{ $customer->roles->pluck('name')->join(', ') ?: '—' }}</td></tr>
                            <tr><th class="text-muted">Language</th><td>{{ $customer->preferred_language }}</td></tr>
                            <tr><th class="text-muted">Timezone</th><td>{{ $customer->timezone }}</td></tr>
                            <tr><th class="text-muted">Consultations</th><td>{{ $customer->consultation_requests_count }}</td></tr>
                            <tr><th class="text-muted">Payments</th><td>{{ $customer->payments_count }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Personal details</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Date of birth</th><td>{{ $customer->customerProfile?->date_of_birth?->format('d M Y') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Gender</th><td>{{ ucfirst($customer->customerProfile?->gender ?? '—') }}</td></tr>
                            <tr><th class="text-muted">Preferred state</th><td>{{ $customer->customerProfile?->preferredState?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Preferred city</th><td>{{ $customer->customerProfile?->preferredCity?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Address</th><td>{{ $customer->customerProfile?->address ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3" id="account-status">Change status or ban customer</h6>
                <form method="POST" action="{{ route('admin.customers.status', $customer) }}">
                    @csrf
                    <select class="form-select mb-3" name="status">
                        @foreach (['active', 'pending', 'suspended', 'banned'] as $option)
                            <option value="{{ $option }}" @selected($customer->status === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-gold w-100" data-confirm="Change this account status?">Update status</button>
                </form>
            </div>

            <div class="admin-card p-3">
                <h6 class="fw-bold mb-2 text-danger">Danger zone</h6>
                <p class="small text-muted">Deactivating bans the account and revokes console and client access.</p>
                <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-outline-danger w-100" data-confirm="Deactivate this customer?">Deactivate account</button>
                </form>
            </div>
        </div>
    </div>
    @include('admin.customers.activity')
@endsection
