@extends('layouts.admin')

@section('title', 'Withdrawal requests')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Withdrawal requests</h1>
        <p class="page-subtitle mb-0">Approve, reject and settle lawyer payout requests.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.withdrawals.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['requested', 'approved', 'rejected', 'paid', 'failed'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Reference</th><th>Lawyer</th><th>Amount</th><th>Fee</th><th>Net</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($withdrawals as $withdrawal)
                        <tr>
                            <td><span class="fw-semibold">{{ $withdrawal->public_id }}</span></td>
                            <td>@include('admin.partials.person', ['personName' => $withdrawal->lawyerProfile?->display_name ?? '—', 'profileId' => $withdrawal->lawyerProfile?->id])</td>
                            <td>₹{{ number_format($withdrawal->amount_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($withdrawal->fee_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($withdrawal->net_minor / 100, 2) }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($withdrawal->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.withdrawals.show', $withdrawal) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No withdrawal requests found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $withdrawals])
    </div>
@endsection
