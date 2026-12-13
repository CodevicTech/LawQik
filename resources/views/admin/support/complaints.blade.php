@extends('layouts.admin')

@section('title', 'Customer complaints')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Customer complaints</h1>
        <p class="page-subtitle mb-0">Investigate disputes raised against consultations.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.complaints.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['open', 'investigating', 'resolved', 'rejected'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Reference</th><th>Consultation</th><th>Opened by</th><th>Reason</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($disputes as $dispute)
                        <tr>
                            <td><span class="fw-semibold">{{ $dispute->public_id }}</span></td>
                            <td>{{ $dispute->consultation?->public_id ?? '—' }}</td>
                            <td>{{ $dispute->opener?->name ?? '—' }}</td>
                            <td>{{ $dispute->reason }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($dispute->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.complaints.show', $dispute) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="admin-empty">No complaints found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $disputes])
    </div>
@endsection
