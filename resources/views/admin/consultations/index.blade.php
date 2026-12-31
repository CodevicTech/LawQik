@extends('layouts.admin')

@section('title', $title)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $title }}</h1>
            <p class="page-subtitle mb-0">
                {{ $mode === 'instant' ? 'Live queue, offers and assignment activity.' : ($mode === 'appointment' ? 'Scheduled consultation bookings.' : 'Complete consultation record with status and financial snapshots.') }}
            </p>
        </div>
        @if ($mode === 'instant')
            <span class="badge badge-admin badge-active"><i class="bi bi-broadcast me-1"></i> Live monitoring</span>
        @endif
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ url()->current() }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Reference, customer or lawyer">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending_payment', 'awaiting_assignment', 'offer_sent', 'waiting_customer_decision', 'accepted', 'active', 'completed', 'cancelled', 'expired', 'disputed', 'refunded'] as $option)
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
                        <th>Lawyer</th>
                        <th>Mode / type</th>
                        <th>Scheduled / requested</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($consultations as $consultation)
                        <tr>
                            <td><a href="{{ route('admin.consultations.show', $consultation) }}">{{ $consultation->public_id }}</a></td>
                            <td>
                                @include('admin.partials.person', ['personName' => $consultation->customer?->name ?? '—', 'clientId' => $consultation->customer?->public_id, 'profileId' => null])
                                <div class="small text-muted">{{ $consultation->customer?->email }}</div>
                            </td>
                            <td>@include('admin.partials.person', ['personName' => $consultation->lawyerProfile?->display_name ?? 'Unassigned', 'profileId' => $consultation->lawyerProfile?->id])</td>
                            <td>
                                {{ ucfirst($consultation->mode) }}
                                <div class="small text-muted">{{ $consultation->consultationType?->name ?? '—' }}</div>
                            </td>
                            <td>{{ ($consultation->scheduled_at ?? $consultation->created_at)?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $consultation->status) }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.consultations.show', $consultation) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No consultations match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $consultations])
    </div>
@endsection
