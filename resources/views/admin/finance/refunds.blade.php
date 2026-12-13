@extends('layouts.admin')

@section('title', 'Refunds')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Refunds</h1>
        <p class="page-subtitle mb-0">All customer and administrator refund requests.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.refunds.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending', 'processing', 'completed', 'failed'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Reference</th><th>Payment</th><th>Consultation</th><th>Amount</th><th>Status</th><th>Reason</th><th>Created</th></tr></thead>
                <tbody>
                    @forelse ($refunds as $refund)
                        <tr>
                            <td><span class="fw-semibold">{{ $refund->public_id }}</span></td>
                            <td>{{ $refund->payment?->public_id ?? '—' }}</td>
                            <td>{{ $refund->consultation?->public_id ?? '—' }}</td>
                            <td>₹{{ number_format($refund->amount_minor / 100, 2) }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($refund->status) }}</span></td>
                            <td>{{ $refund->reason }}</td>
                            <td>{{ $refund->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No refunds found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $refunds])
    </div>
@endsection
