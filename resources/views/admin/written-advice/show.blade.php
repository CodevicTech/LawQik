@extends('layouts.admin')

@section('title', 'Written advice detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $order->public_id }}</h1>
            <p class="page-subtitle mb-0">
                {{ $order->subject }} ·
                <span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span>
            </p>
        </div>
        <a href="{{ route('admin.written-advice.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Request record</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Customer</th><td>@include('admin.partials.person', ['personName' => $order->customer?->name ?? '—', 'clientId' => $order->customer?->public_id, 'profileId' => null]) ({{ $order->customer?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Advocate</th><td>@include('admin.partials.person', ['personName' => $order->lawyerProfile?->display_name ?? 'Unassigned', 'profileId' => $order->lawyerProfile?->id])</td></tr>
                            <tr><th class="text-muted">Expertise</th><td>{{ $order->subcategory?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Service order</th><td>{{ $order->serviceOrder?->public_id ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Total</th><td>₹{{ number_format((int) ($order->serviceOrder?->total_minor ?? 0) / 100, 2) }} {{ $order->serviceOrder?->currency ?? '' }}</td></tr>
                            <tr><th class="text-muted">Commission / payout</th><td>₹{{ number_format((int) ($order->serviceOrder?->platform_commission_minor ?? 0) / 100, 2) }} / ₹{{ number_format((int) ($order->serviceOrder?->lawyer_payout_minor ?? 0) / 100, 2) }}</td></tr>
                            <tr><th class="text-muted">Follow-ups</th><td>{{ $order->followups_used }} of {{ $order->followup_limit }} used</td></tr>
                            <tr><th class="text-muted">Response deadline</th><td>{{ $order->response_deadline_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Delivery deadline</th><td>{{ $order->delivery_deadline_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Assigned / delivered</th><td>{{ $order->assigned_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') ?? '—' }} / {{ $order->delivered_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Completed</th><td>{{ $order->completed_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Cancellation</th><td>{{ $order->cancellation_reason ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Question</h5></div>
                <div class="p-3">{!! nl2br(e($order->question)) !!}</div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Conversation</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>When</th><th>From</th><th>Kind</th><th>Message</th></tr></thead>
                        <tbody>
                            @forelse ($order->messages as $message)
                                <tr>
                                    <td class="text-nowrap">{{ $message->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</td>
                                    <td>{{ ucfirst($message->sender_role) }}</td>
                                    <td>{{ str_replace('_', ' ', $message->kind) }}</td>
                                    <td>
                                        {!! nl2br(e($message->body ?? '')) !!}
                                        @if ($message->attachment_id)
                                            <div class="small text-muted">Attachment #{{ $message->attachment_id }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="admin-empty">No messages yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3">Payment</h6>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Reference</th><th>Status</th><th>Total</th></tr></thead>
                        <tbody>
                            @forelse ($order->serviceOrder?->payments ?? [] as $payment)
                                <tr>
                                    <td class="small">{{ $payment->public_id }}</td>
                                    <td>{{ ucfirst($payment->status) }}</td>
                                    <td>₹{{ number_format((int) $payment->total_minor / 100, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="admin-empty">No payments.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card p-3">
                <h6 class="fw-bold mb-3">Invoice</h6>
                @if ($order->serviceOrder?->invoice)
                    <p class="mb-1 small">Reference: {{ $order->serviceOrder->invoice->public_id }}</p>
                    <p class="mb-1 small">Amount: ₹{{ number_format((int) $order->serviceOrder->invoice->amount_minor / 100, 2) }}</p>
                    <p class="mb-0 small">Issued: {{ $order->serviceOrder->invoice->issued_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</p>
                @else
                    <p class="text-muted mb-0 small">No invoice issued.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
