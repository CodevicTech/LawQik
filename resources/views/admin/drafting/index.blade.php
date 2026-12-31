@extends('layouts.admin')

@section('title', 'Drafting & approvals')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Drafting &amp; approvals</h1>
        <p class="page-subtitle mb-0">AI drafts remain preliminary until an advocate submits and approves a version.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.drafting.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Reference, draft type, customer or lawyer">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending_payment', 'ai_drafting', 'awaiting_review', 'lawyer_review', 'approved', 'delivered', 'completed', 'cancelled', 'refunded', 'failed'] as $option)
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
                        <th>Reference</th><th>Customer</th><th>Draft type</th><th>Advocate</th>
                        <th>Latest version</th><th>Status</th><th>Created</th><th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        @php
                            $latest = $order->versions->sortByDesc('version_number')->first();
                        @endphp
                        <tr>
                            <td><span class="fw-semibold">{{ $order->public_id }}</span></td>
                            <td>{{ $order->user?->name ?? '—' }}<div class="small text-muted">{{ $order->user?->email }}</div></td>
                            <td>{{ str_replace('_', ' ', $order->draft_type) }}</td>
                            <td>@include('admin.partials.person', ['personName' => $order->lawyer?->name ?? 'Unassigned', 'profileId' => $order->lawyer?->lawyerProfile?->id, 'clientId' => $order->lawyer?->account_type === 'customer' ? $order->lawyer?->id : null])</td>
                            <td>
                                @if ($latest)
                                    v{{ $latest->version_number }} · {{ ucfirst($latest->author_role) }}
                                    @if ($latest->is_approved)<span class="badge badge-admin badge-success">Approved</span>@endif
                                @else
                                    —
                                @endif
                            </td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span></td>
                            <td>{{ $order->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td class="text-end"><a href="{{ route('admin.drafting.show', $order) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No drafts match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $orders])
    </div>
@endsection
