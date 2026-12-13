@extends('layouts.admin')

@section('title', 'Customers')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Customers</h1>
            <p class="page-subtitle mb-0">Manage every customer account, status and profile.</p>
        </div>
        <a href="{{ route('admin.customers.create') }}" class="btn btn-gold">
            <i class="bi bi-plus-lg me-2"></i> Add customer
        </a>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.customers.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Name, email or phone">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['active', 'pending', 'suspended', 'banned'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end">
                <button class="btn btn-outline-navy w-100" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        @php
                            $badge = match ($customer->status) {
                                'active' => 'badge-active',
                                'pending' => 'badge-warning',
                                'suspended' => 'badge-danger',
                                'banned' => 'badge-danger',
                                default => 'badge-info',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.customers.show', $customer) }}">{{ $customer->name }}</a>
                                <div class="small text-muted">{{ $customer->email }}</div>
                            </td>
                            <td>{{ $customer->phone_e164 ?? '—' }}</td>
                            <td>
                                {{ $customer->customerProfile?->preferredState?->name ?? '—' }}
                                @if ($customer->customerProfile?->preferredCity)
                                    <div class="small text-muted">{{ $customer->customerProfile->preferredCity->name }}</div>
                                @endif
                            </td>
                            <td><span class="badge badge-admin {{ $badge }}">{{ ucfirst($customer->status) }}</span></td>
                            <td>{{ $customer->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                <form class="d-inline" method="POST" action="{{ route('admin.customers.destroy', $customer) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Deactivate this customer?" title="Deactivate"><i class="bi bi-person-x"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="admin-empty">No customers match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('admin.partials.pagination', ['paginator' => $customers])
    </div>
@endsection
