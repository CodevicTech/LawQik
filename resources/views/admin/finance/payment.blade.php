@extends('layouts.admin')

@section('title', 'Payment detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $payment->public_id }}</h1>
            <p class="page-subtitle mb-0">Status: {{ str_replace('_', ' ', $payment->status) }} · ₹{{ number_format($payment->total_minor / 100, 2) }}</p>
        </div>
        <a href="{{ route('admin.payments.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Payment details</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Customer</th><td>@include('admin.partials.person', ['personName' => $payment->customer?->name ?? '—', 'clientId' => $payment->customer?->public_id, 'profileId' => null]) ({{ $payment->customer?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Consultation</th><td>{{ $payment->consultation?->public_id ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Provider</th><td>{{ $payment->provider }} / {{ $payment->provider_payment_id ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Amount / tax</th><td>₹{{ number_format($payment->amount_minor / 100, 2) }} / ₹{{ number_format($payment->tax_minor / 100, 2) }}</td></tr>
                            <tr><th class="text-muted">Captured</th><td>{{ $payment->captured_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Transactions &amp; ledger</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Type</th><th>Amount</th><th>Status</th><th>Created</th></tr></thead>
                        <tbody>
                            @forelse ($payment->transactions as $transaction)
                                <tr>
                                    <td>{{ ucfirst($transaction->type) }}</td>
                                    <td>₹{{ number_format($transaction->amount_minor / 100, 2) }}</td>
                                    <td>{{ ucfirst($transaction->status) }}</td>
                                    <td>{{ $transaction->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="admin-empty">No transactions recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Refunds</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Reason</th></tr></thead>
                        <tbody>
                            @forelse ($payment->refunds as $refund)
                                <tr>
                                    <td>{{ $refund->public_id }}</td>
                                    <td>₹{{ number_format($refund->amount_minor / 100, 2) }}</td>
                                    <td><span class="badge badge-admin badge-info">{{ ucfirst($refund->status) }}</span></td>
                                    <td>{{ $refund->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="admin-empty">No refunds recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @if ($payment->status === 'pending' || $payment->status === 'authorized')
                <div class="admin-card p-3 mb-3">
                    <h6 class="fw-bold mb-3">Capture payment</h6>
                    <form method="POST" action="{{ route('admin.payments.capture', $payment) }}">
                        @csrf
                        <input class="form-control mb-2" name="provider_payment_id" placeholder="Provider payment ID (optional)">
                        <button class="btn btn-gold w-100" data-confirm="Capture this payment?">Capture</button>
                    </form>
                </div>
            @endif

            @if ($refundRemaining > 0 && in_array($payment->status, ['captured', 'partially_refunded'], true))
                <div id="refund" class="admin-card p-3">
                    <h6 class="fw-bold mb-3">Issue refund</h6>
                    <form method="POST" action="{{ route('admin.payments.refund', $payment) }}">
                        @csrf
                        <label class="form-label" for="amount_minor">Amount in paise</label>
                        <input class="form-control mb-2" id="amount_minor" type="number" name="amount_minor" min="1" max="{{ $refundRemaining }}" value="{{ old('amount_minor', $refundRemaining) }}" required>
                        <label class="form-label" for="refund_reason">Reason</label>
                        <textarea class="form-control mb-2" id="refund_reason" name="reason" rows="3" maxlength="500" required>{{ old('reason') }}</textarea>
                        <button class="btn btn-outline-danger w-100" data-confirm="Process this refund?">Refund</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
