@extends('layouts.admin')

@section('title', 'Customer detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $customer->name }}</h1>
            <p class="page-subtitle mb-0">{{ $customer->email }} · {{ $customer->public_id }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-outline-navy"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('admin.customers.index') }}" class="btn btn-light border">Back</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Account profile</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Status</th><td><span class="badge badge-admin badge-info">{{ ucfirst($customer->status) }}</span></td></tr>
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
                <h6 class="fw-bold mb-3">Change status</h6>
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
@endsection
