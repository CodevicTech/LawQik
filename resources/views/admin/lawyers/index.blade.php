@extends('layouts.admin')

@section('title', 'Lawyers')

@section('content')
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
        <h1 class="page-title h3 mb-1">Lawyers</h1>
        <p class="page-subtitle mb-0">Review profiles, verification state and practice details.</p>
        </div>
        @if(auth()->user()->hasRole('admin'))
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="{{ route('admin.lawyers.demo') }}">
                    @csrf
                    <button class="btn btn-outline-navy">Add demo lawyers</button>
                </form>
                <a class="btn btn-gold" href="{{ route('admin.lawyers.create') }}">Add lawyer</a>
            </div>
        @endif
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.lawyers.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Name, email or bar number">
            </div>
            <div>
                <label class="form-label small" for="status">Verification status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['draft', 'submitted', 'under_review', 'needs_correction', 'approved', 'rejected', 'suspended', 'revoked'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Lawyer</th>
                        <th>Bar registration</th>
                        <th>Wallet balance</th>
                        <th>Practice location</th>
                        <th>Verification</th>
                        <th>Account</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lawyers as $lawyer)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.lawyers.show', $lawyer) }}">{{ $lawyer->display_name }}</a>
                                <div class="small text-muted">{{ $lawyer->user?->email }}</div>
                            </td>
                            <td>{{ $lawyer->bar_registration_number ?? '—' }}</td>
                            <td>₹{{ number_format(($lawyer->wallet?->available_minor ?? 0) / 100, 2) }}</td>
                            <td>{{ $lawyer->practiceState?->name ?? '—' }}</td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $lawyer->verification_status) }}</span></td>
                            <td>
                                <span class="badge badge-admin {{ $lawyer->user?->status === 'active' ? 'badge-active' : 'badge-danger' }}">{{ ucfirst($lawyer->user?->status ?? 'unknown') }}</span>
                                <div class="small text-muted mt-1">{{ $lawyer->accepts_instant ? 'Instant on' : 'Instant off' }}</div>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.lawyers.show', $lawyer) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a>
                                <a href="{{ route('admin.lawyers.edit', $lawyer) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No lawyers match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $lawyers])
    </div>
@endsection
