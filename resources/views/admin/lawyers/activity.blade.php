<section id="services" class="mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between my-3 gap-2">
        <h2 class="h4 m-0">Services and requests</h2>
        @if(auth()->user()->hasRole('admin'))
            <a class="btn btn-outline-navy" href="{{ route('admin.lawyer-service-requests.index', ['lawyer_profile_id' => $lawyer->id]) }}">Manage service requests</a>
        @endif
    </div>
    @include('admin.lawyers.history-table', [
        'title' => 'Current service settings', 'headers' => ['Service', 'Setting', 'Expertise eligibility'],
        'rows' => collect($services)->map(fn ($item) => [null, [$item[0], $item[1] ? 'On' : 'Off', $item[2] ? 'Eligible' : 'Approval required']]),
    ])
    @include('admin.lawyers.history-table', [
        'title' => 'Current service requests', 'headers' => ['Service', 'Status', 'Reason', 'First submitted', 'Last updated'],
        'rows' => $serviceRequests->map(fn ($row) => [null, [$requestNames[$row->service_key], $label($row->status), $row->reason ?? '—', $ist($row->created_at), $ist($row->updated_at)]]),
        'page' => $serviceRequests,
    ])
    @include('admin.lawyers.history-table', [
        'title' => 'Service request activity', 'headers' => ['Service', 'Status', 'Reason', 'Date and time'],
        'rows' => $serviceHistory->map(fn ($row) => [null, [$row->after['service_title'] ?? $row->after['service_key'], $label($row->after['status']), $row->after['reason'] ?? '—', $ist($row->created_at)]]),
        'page' => $serviceHistory,
    ])
</section>

<section id="orders" class="mb-4">
    <h2 class="h4">Orders and offers</h2>
    <div class="d-flex flex-wrap gap-2 my-3" aria-label="Filter assigned orders">
        <a class="btn btn-sm {{ $orderStatus === '' ? 'btn-gold' : 'btn-outline-navy' }}" href="{{ request()->fullUrlWithoutQuery(['order_status', 'orders']) }}#orders">All orders</a>
        @foreach ($orderCounts as $status => $count)
            <a class="btn btn-sm {{ $orderStatus === $status ? 'btn-gold' : 'btn-outline-navy' }}" href="{{ request()->fullUrlWithQuery(['order_status' => $status, 'orders' => 1]) }}#orders">{{ $label($status) }} ({{ $count }})</a>
        @endforeach
    </div>
    @include('admin.lawyers.history-table', [
        'title' => 'Assigned orders', 'headers' => ['Reference', 'Order type', 'Status', 'Created'],
        'rows' => $orderRows->map(fn ($row) => [route($orderRoutes[$row->kind], $row->public_id), [$row->public_id, $row->kind === 'consultations' ? 'Consultation / service booking' : $row->kind, $label($row->status), $ist($row->created_at)]]),
        'page' => $orderRows,
    ])
    @include('admin.lawyers.history-table', [
        'title' => 'Consultation offer history', 'headers' => ['Consultation', 'Outcome', 'Reason', 'Offered', 'Responded'],
        'rows' => $offers->map(fn ($row) => [$row->consultation ? route('admin.consultations.show', $row->consultation) : null,
            [$row->consultation?->public_id ?? '—', $label($row->status), $row->response_note ?? '—', $ist($row->offered_at), $ist($row->responded_at)]]),
        'page' => $offers,
    ])
</section>

<section id="finances" class="mb-4">
    <h2 class="h4">Wallet and payments</h2>
    <dl class="d-flex flex-wrap gap-4 admin-card p-3 my-3">
        <div><dt>Available balance</dt><dd>{{ $money($lawyer->wallet?->available_minor ?? 0) }}</dd></div>
        <div><dt>Pending earnings</dt><dd>{{ $money($lawyer->wallet?->pending_minor ?? 0) }}</dd></div>
        <div><dt>Lifetime earnings</dt><dd>{{ $money($lawyer->wallet?->lifetime_earned_minor ?? 0) }}</dd></div>
        <div><dt>Open withdrawal requests</dt><dd>{{ $pendingWithdrawals }}</dd></div>
    </dl>
    @include('admin.lawyers.history-table', [
        'title' => 'Withdrawal requests and history', 'headers' => ['Reference', 'Status', 'Amount requested', 'Net payout', 'Requested', 'Paid', 'Reason'],
        'rows' => $withdrawals->map(fn ($row) => [route('admin.withdrawals.show', $row), [$row->public_id, $label($row->status), $money($row->amount_minor, $row->currency), $money($row->net_minor, $row->currency), $ist($row->requested_at ?? $row->created_at), $ist($row->paid_at), $row->failure_reason ?? '—']]),
        'page' => $withdrawals,
    ])
    @include('admin.lawyers.history-table', [
        'title' => 'Customer payments for assigned orders', 'headers' => ['Payment', 'Status', 'Total charged', 'Created', 'Captured'],
        'rows' => $payments->map(fn ($row) => [route('admin.payments.show', $row), [$row->public_id, $label($row->status), $money($row->total_minor, $row->currency), $ist($row->created_at), $ist($row->captured_at)]]),
        'page' => $payments,
    ])
    @include('admin.lawyers.history-table', [
        'title' => 'Wallet transactions', 'headers' => ['Description', 'Direction', 'Amount', 'Date and time'],
        'rows' => $walletHistory->map(fn ($row) => [null, [$row->description ?? 'Wallet transaction', $label($row->direction), $money($row->amount_minor, $row->currency), $ist($row->created_at)]]),
        'page' => $walletHistory,
    ])
</section>

<section id="reviews">
    <h2 class="h4">Reviews and ratings</h2>
    <p>Average rating {{ $lawyer->average_rating ?? '—' }} · {{ $lawyer->published_reviews_count }} published reviews</p>
    @include('admin.lawyers.history-table', [
        'title' => 'Review history', 'headers' => ['Customer', 'Rating', 'Review', 'Moderation status', 'Submitted'],
        'rows' => $reviews->map(fn ($row) => [$row->consultation ? route('admin.consultations.show', $row->consultation) : null, [$row->customer?->name ?? '—', $row->rating.'/5', $row->comment ?? '—', $label($row->status), $ist($row->created_at)]]),
        'page' => $reviews,
    ])
</section>
