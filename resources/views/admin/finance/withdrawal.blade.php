@extends('layouts.admin')

@section('title', 'Withdrawal detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $withdrawal->public_id }}</h1>
            <p class="page-subtitle mb-0">@include('admin.partials.person', ['personName' => $withdrawal->lawyerProfile?->display_name, 'profileId' => $withdrawal->lawyerProfile?->id]) · {{ ucfirst($withdrawal->status) }}</p>
        </div>
        <a href="{{ route('admin.withdrawals.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card">
                <div class="admin-card-header"><h5>Request details</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Lawyer</th><td>@include('admin.partials.person', ['personName' => $withdrawal->lawyerProfile?->display_name ?? '—', 'profileId' => $withdrawal->lawyerProfile?->id])</td></tr>
                            <tr><th class="text-muted">Payout account</th><td>{{ $withdrawal->payoutAccount ? ucfirst($withdrawal->payoutAccount->type).' · '.$withdrawal->payoutAccount->holder_name : '—' }}</td></tr>
                            <tr><th class="text-muted">Amount / fee / net</th><td>₹{{ number_format($withdrawal->amount_minor / 100, 2) }} / ₹{{ number_format($withdrawal->fee_minor / 100, 2) }} / ₹{{ number_format($withdrawal->net_minor / 100, 2) }}</td></tr>
                            <tr><th class="text-muted">Requested</th><td>{{ $withdrawal->requested_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Reviewer</th><td>{{ $withdrawal->reviewer?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Provider reference</th><td>{{ $withdrawal->provider_reference ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Failure reason</th><td>{{ $withdrawal->failure_reason ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @if (in_array($withdrawal->status, ['requested'], true))
                <div class="admin-card p-3 mb-3">
                    <h6 class="fw-bold mb-3">Review request</h6>
                    <form method="POST" action="{{ route('admin.withdrawals.review', $withdrawal) }}">
                        @csrf
                        <select class="form-select mb-2" name="decision" required>
                            <option value="approve">Approve</option>
                            <option value="reject">Reject</option>
                        </select>
                        <textarea class="form-control mb-2" name="notes" rows="3" placeholder="Review notes"></textarea>
                        <button class="btn btn-gold w-100" data-confirm="Record this withdrawal decision?">Submit decision</button>
                    </form>
                </div>
            @endif

            @if ($withdrawal->status === 'approved')
                <div class="admin-card p-3 mb-3">
                    <h6 class="fw-bold mb-3">Mark as paid</h6>
                    <form method="POST" action="{{ route('admin.withdrawals.paid', $withdrawal) }}">
                        @csrf
                        <input class="form-control mb-2" name="reference" placeholder="NEFT / UTR reference" required>
                        <button class="btn btn-outline-navy w-100" data-confirm="Mark this withdrawal as paid?">Mark paid</button>
                    </form>
                </div>
                <div class="admin-card p-3">
                    <h6 class="fw-bold mb-3">Mark as failed</h6>
                    <form method="POST" action="{{ route('admin.withdrawals.fail', $withdrawal) }}">
                        @csrf
                        <textarea class="form-control mb-2" name="reason" rows="3" placeholder="Failure reason" required></textarea>
                        <button class="btn btn-outline-danger w-100" data-confirm="Mark this withdrawal as failed and release the hold?">Mark failed</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
