@extends('layouts.admin')

@section('title', 'Document analysis detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $order->public_id }}</h1>
            <p class="page-subtitle mb-0">
                <span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span>
                @if ($order->lawyer_review_requested)
                    <span class="badge badge-admin badge-warning">Advocate review requested</span>
                @endif
            </p>
        </div>
        <a href="{{ route('admin.document-analysis.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Analysis record</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Customer</th><td>{{ $order->user?->name ?? '—' }} ({{ $order->user?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Assigned advocate</th><td>@include('admin.partials.person', ['personName' => $order->lawyer?->name ?? 'Unassigned', 'profileId' => $order->lawyer?->lawyerProfile?->id, 'clientId' => $order->lawyer?->account_type === 'customer' ? $order->lawyer?->id : null])</td></tr>
                            <tr><th class="text-muted">Service order</th><td>{{ $order->serviceOrder?->public_id ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Language</th><td>{{ strtoupper((string) $order->language) }}</td></tr>
                            <tr><th class="text-muted">Failure reason</th><td>{{ $order->failure_reason ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Retention until</th><td>{{ $order->retention_until?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($order->result)
                <div class="admin-card">
                    <div class="admin-card-header"><h5>Structured result</h5></div>
                    <div class="table-responsive">
                        <table class="admin-table">
                            <tbody>
                                <tr><th class="text-muted">Classification</th><td>{{ $order->result->classification }}</td></tr>
                                <tr><th class="text-muted">Advocate reviewed</th><td>{{ $order->result->advocate_reviewed ? 'Yes' : 'No — AI-generated only' }}</td></tr>
                                <tr><th class="text-muted">AI approval claim</th><td>{{ ($order->result->metadata['advocate_approved'] ?? false) ? 'Yes' : 'No' }}</td></tr>
                                <tr><th class="text-muted">Parties</th><td>{{ implode(', ', $order->result->parties ?? []) ?: '—' }}</td></tr>
                                <tr><th class="text-muted">Risks</th><td>{{ implode(', ', $order->result->risks ?? []) ?: '—' }}</td></tr>
                                <tr><th class="text-muted">Next steps</th><td>{{ implode(', ', $order->result->next_steps ?? []) ?: '—' }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="admin-card p-4 text-muted">No analysis result was generated for this order.</div>
            @endif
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
