@extends('layouts.admin')

@section('title', 'Drafting detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $order->public_id }}</h1>
            <p class="page-subtitle mb-0">
                {{ str_replace('_', ' ', $order->draft_type) }} ·
                <span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span>
            </p>
        </div>
        <a href="{{ route('admin.drafting.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Draft record</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Customer</th><td>{{ $order->user?->name ?? '—' }} ({{ $order->user?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Assigned advocate</th><td>@include('admin.partials.person', ['personName' => $order->lawyer?->name ?? 'Unassigned', 'profileId' => $order->lawyer?->lawyerProfile?->id, 'clientId' => $order->lawyer?->account_type === 'customer' ? $order->lawyer?->id : null])</td></tr>
                            <tr><th class="text-muted">Service order</th><td>{{ $order->serviceOrder?->public_id ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Language</th><td>{{ strtoupper((string) $order->language) }}</td></tr>
                            <tr><th class="text-muted">Approved at</th><td>{{ $order->approved_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Delivered at</th><td>{{ $order->delivered_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Failure reason</th><td>{{ $order->failure_reason ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Versions</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Version</th><th>Author</th><th>AI generated</th><th>Advocate approved</th><th>Approved by</th><th>Created</th></tr></thead>
                        <tbody>
                            @forelse ($order->versions->sortByDesc('version_number') as $version)
                                <tr>
                                    <td>v{{ $version->version_number }}</td>
                                    <td>{{ ucfirst($version->author_role) }}</td>
                                    <td>{{ ($version->metadata['ai_generated'] ?? false) ? 'Yes' : 'No' }}</td>
                                    <td>{{ $version->is_approved ? 'Yes' : 'No' }}</td>
                                    <td>{{ $version->approver?->name ?? '—' }}</td>
                                    <td>{{ $version->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="admin-empty">No versions generated yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3">
                <h6 class="fw-bold mb-3">Payment</h6>
                @forelse ($order->serviceOrder?->payments ?? [] as $payment)
                    <p class="mb-1 small">{{ $payment->public_id }} · {{ ucfirst($payment->status) }} · ₹{{ number_format((int) $payment->total_minor / 100, 2) }}</p>
                @empty
                    <p class="text-muted small mb-0">No payments.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
