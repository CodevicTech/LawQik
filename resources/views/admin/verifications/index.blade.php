@extends('layouts.admin')

@section('title', 'Verification queue')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Lawyer verification queue</h1>
        <p class="page-subtitle mb-0">Review submitted documents and control approval, rejection and activation.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.verifications.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Name, bar number or email">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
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
                        <th>Bar number</th>
                        <th>Documents</th>
                        <th>Verification</th>
                        <th>Submitted</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($profiles as $profile)
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.lawyers.show', $profile) }}">{{ $profile->display_name }}</a>
                                <div class="small text-muted">{{ $profile->user?->email }}</div>
                            </td>
                            <td>{{ $profile->bar_registration_number ?? '—' }}</td>
                            <td>{{ $profile->verificationDocuments->count() }}</td>
                            <td><span class="badge badge-admin badge-info">{{ $profile->verification_status === 'draft' ? 'Pending documents' : str_replace('_', ' ', $profile->verification_status) }}</span></td>
                            <td>{{ $profile->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.verifications.show', $profile) }}" class="btn btn-sm btn-gold">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="admin-empty">No verification records match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $profiles])
    </div>
@endsection
