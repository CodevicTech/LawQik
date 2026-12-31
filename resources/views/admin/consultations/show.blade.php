@extends('layouts.admin')

@section('title', 'Consultation detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $consultation->public_id }}</h1>
            <p class="page-subtitle mb-0">
                {{ ucfirst($consultation->mode) }} · {{ $consultation->consultationType?->name ?? '—' }} ·
                <span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $consultation->status) }}</span>
            </p>
        </div>
        <a href="{{ url()->previous() }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Consultation record</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th class="text-muted">Customer</th><td>@include('admin.partials.person', ['personName' => $consultation->customer?->name ?? '—', 'clientId' => $consultation->customer?->public_id, 'profileId' => null]) ({{ $consultation->customer?->email ?? '—' }})</td></tr>
                            <tr><th class="text-muted">Lawyer</th><td>@include('admin.partials.person', ['personName' => $consultation->lawyerProfile?->display_name ?? 'Unassigned', 'profileId' => $consultation->lawyerProfile?->id])</td></tr>
                            <tr><th class="text-muted">Expertise</th><td>{{ $consultation->category?->name ?? '—' }} / {{ $consultation->subcategory?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Requested</th><td>{{ $consultation->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td></tr>
                            <tr><th class="text-muted">Scheduled</th><td>{{ $consultation->scheduled_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Started / ended</th><td>{{ $consultation->started_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') ?? '—' }} / {{ $consultation->ended_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Duration</th><td>Expected {{ $consultation->expected_duration_minutes }} min · Billed {{ $consultation->billed_minutes }} min</td></tr>
                            <tr><th class="text-muted">Total</th><td>₹{{ number_format($consultation->total_minor / 100, 2) }} {{ $consultation->currency }}</td></tr>
                            <tr><th class="text-muted">Commission / payout</th><td>₹{{ number_format($consultation->platform_commission_minor / 100, 2) }} / ₹{{ number_format($consultation->lawyer_payout_minor / 100, 2) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Status timeline</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Event</th><th>From</th><th>To</th><th>Actor</th><th>Created</th></tr></thead>
                        <tbody>
                            @forelse ($consultation->events as $event)
                                <tr>
                                    <td>{{ str_replace('_', ' ', $event->event_type) }}</td>
                                    <td>{{ str_replace('_', ' ', $event->from_status ?? '—') }}</td>
                                    <td>{{ str_replace('_', ' ', $event->to_status ?? '—') }}</td>
                                    <td>{{ $event->actor_type }}</td>
                                    <td>{{ $event->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="admin-empty">No events recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($consultation->mode === 'instant')
                <div class="admin-card">
                    <div class="admin-card-header"><h5>Lawyer offers</h5></div>
                    <div class="table-responsive">
                        <table class="admin-table">
                            <thead><tr><th>Attempt</th><th>Lawyer</th><th>Status</th><th>Score</th><th>Offered</th></tr></thead>
                            <tbody>
                                @forelse ($consultation->offers as $offer)
                                    <tr>
                                        <td>#{{ $offer->attempt_no }}</td>
                                        <td>@include('admin.partials.person', ['personName' => $offer->lawyerProfile?->display_name ?? '—', 'profileId' => $offer->lawyerProfile?->id])</td>
                                        <td><span class="badge badge-admin badge-info">{{ ucfirst($offer->status) }}</span></td>
                                        <td>{{ $offer->score ?? '—' }}</td>
                                        <td>{{ $offer->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="admin-empty">No offers created yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3 mb-3">
                @if($consultation->requiresAdminAssignment())
                    @include('admin.partials.assign-order')
                @else
                <h6 class="fw-bold mb-3">{{ $consultation->lawyer_profile_id ? 'Replace lawyer' : 'Assign lawyer' }}</h6>
                <form method="POST" action="{{ route('admin.consultations.reassign', $consultation) }}">
                    @csrf
                    <select class="form-select mb-2" name="lawyer_profile_id" required>
                        <option value="">Choose lawyer…</option>
                        @foreach ($lawyers as $lawyer)
                            <option value="{{ $lawyer->id }}">{{ $lawyer->display_name }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-navy w-100" data-confirm="Save this lawyer assignment?">Save assignment</button>
                </form>
                @endif
            </div>

            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3">Extend duration</h6>
                <form method="POST" action="{{ route('admin.consultations.extend', $consultation) }}">
                    @csrf
                    <div class="input-group mb-2">
                        <input class="form-control" type="number" name="minutes" min="1" max="240" value="15" required>
                        <span class="input-group-text">minutes</span>
                    </div>
                    <button class="btn btn-outline-navy w-100" data-confirm="Extend the expected duration?">Extend</button>
                </form>
            </div>

            <div class="admin-card p-3">
                <h6 class="fw-bold mb-3 text-danger">Force cancel</h6>
                <form method="POST" action="{{ route('admin.consultations.cancel', $consultation) }}">
                    @csrf
                    <input class="form-control mb-2" name="reason_code" placeholder="Reason code" required>
                    <textarea class="form-control mb-2" name="reason_text" rows="3" placeholder="Reason details"></textarea>
                    <button class="btn btn-outline-danger w-100" data-confirm="Force cancel this consultation?">Cancel consultation</button>
                </form>
            </div>
        </div>
    </div>
    @if ($consultation->payments->isNotEmpty())
        <section class="admin-card p-3 mt-3">
            <h2 class="h6">Payments and refunds</h2>
            @foreach ($consultation->payments as $payment)
                <a class="d-block" href="{{ route('admin.payments.show', $payment) }}{{ in_array($payment->status, ['captured', 'partially_refunded'], true) ? '#refund' : '' }}">
                    ₹{{ number_format($payment->total_minor / 100, 2) }} · {{ ucfirst($payment->status) }} · {{ in_array($payment->status, ['captured', 'partially_refunded'], true) ? 'Issue refund' : 'View payment' }}
                </a>
            @endforeach
        </section>
    @endif
    @if ($messages !== null)
        <section class="admin-card p-3 mt-3" id="chat-history">
            <h2 class="h6">Consultation chat history</h2>
            @forelse ($messages as $message)
                <div class="border-bottom py-2">
                    <strong>{{ $message->sender?->name ?? ucfirst($message->sender_type) }}</strong>
                    <small class="text-muted">{{ $message->created_at?->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' }}</small>
                    <div style="white-space: pre-wrap; overflow-wrap: anywhere">{{ $message->body }}</div>
                    @if ($message->attachment_id)<small>Attachment recorded</small>@endif
                </div>
            @empty
                <p class="text-muted mb-0">No consultation messages.</p>
            @endforelse
            @include('admin.partials.pagination', ['paginator' => $messages])
        </section>
    @endif
@endsection
