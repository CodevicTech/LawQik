@extends('layouts.admin')

@section('title', 'Written advice')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Written advice</h1>
            <p class="page-subtitle mb-0">Oversight of fixed-price written advice requests and advocate delivery.</p>
        </div>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.written-advice.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Reference, subject, customer or lawyer">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending_payment', 'awaiting_lawyer', 'assigned', 'in_progress', 'delivered', 'completed', 'cancelled', 'refunded', 'rejected', 'expired', 'disputed'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Advocate</th>
                        <th>Subject</th>
                        <th>Price</th>
                        <th>Follow-ups</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><span class="fw-semibold">{{ $order->public_id }}</span></td>
                            <td>
                                @include('admin.partials.person', ['personName' => $order->customer?->name ?? '—', 'clientId' => $order->customer?->public_id, 'profileId' => null])
                                <div class="small text-muted">{{ $order->customer?->email }}</div>
                            </td>
                            <td>@include('admin.partials.person', ['personName' => $order->lawyerProfile?->display_name ?? 'Unassigned', 'profileId' => $order->lawyerProfile?->id])</td>
                            <td>{{ $order->subject }}</td>
                            <td>₹{{ number_format((int) ($order->serviceOrder?->total_minor ?? 0) / 100, 2) }}</td>
                            <td>{{ $order->followups_used }} / {{ $order->followup_limit }}</td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span></td>
                            <td>{{ $order->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.written-advice.show', $order) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="admin-empty">No written advice requests match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $orders])
    </div>
@endsection
