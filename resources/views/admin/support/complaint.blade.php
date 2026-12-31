@extends('layouts.admin')

@section('title', 'Complaint detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $dispute->public_id }}</h1>
            <p class="page-subtitle mb-0">Consultation {{ $dispute->consultation?->public_id ?? '—' }} · {{ ucfirst($dispute->status) }}</p>
        </div>
        <a href="{{ route('admin.complaints.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card">
                <div class="admin-card-header"><h5>Complaint details</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Opened by</th><td>{{ $dispute->opener?->name ?? '—' }} ({{ $dispute->opener?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Customer</th><td>@include('admin.partials.person', ['personName' => $dispute->consultation?->customer?->name ?? '—', 'clientId' => $dispute->consultation?->customer?->public_id, 'profileId' => null])</td></tr>
                            <tr><th class="text-muted">Lawyer</th><td>@include('admin.partials.person', ['personName' => $dispute->consultation?->lawyerProfile?->display_name ?? '—', 'profileId' => $dispute->consultation?->lawyerProfile?->id])</td></tr>
                            <tr><th class="text-muted">Reason</th><td>{{ $dispute->reason }}</td></tr>
                            <tr><th class="text-muted">Resolution</th><td>{{ $dispute->resolution['summary'] ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Resolved at</th><td>{{ $dispute->resolved_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if (in_array($dispute->status, ['open', 'investigating'], true))
            <div class="col-lg-4">
                <div class="admin-card p-3">
                    <h6 class="fw-bold mb-3">Resolve complaint</h6>
                    <form method="POST" action="{{ route('admin.complaints.resolve', $dispute) }}">
                        @csrf
                        <select class="form-select mb-2" name="decision" required>
                            <option value="resolve">Resolve in customer's favour</option>
                            <option value="reject">Reject complaint</option>
                        </select>
                        <textarea class="form-control mb-2" name="summary" rows="4" required placeholder="Resolution summary"></textarea>
                        <button class="btn btn-gold w-100" data-confirm="Record this complaint decision?">Submit decision</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
