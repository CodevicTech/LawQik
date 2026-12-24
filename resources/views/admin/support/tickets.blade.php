@extends('layouts.admin')

@section('title', 'Support tickets')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Support tickets</h1>
        <p class="page-subtitle mb-0">Assign, reply to and close customer support requests.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.tickets.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['open', 'pending', 'resolved', 'closed'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Reference</th><th>Subject</th><th>Requester</th><th>Assignee</th><th>Priority</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td><span class="fw-semibold">{{ $ticket->public_id }}</span></td>
                            <td>{{ $ticket->subject }}</td>
                            <td>@include('admin.partials.person', ['personName' => $ticket->user?->name ?? '—', 'profileId' => $ticket->user?->lawyerProfile?->id, 'clientId' => $ticket->user?->account_type === 'customer' ? $ticket->user?->public_id : null])</td>
                            <td>{{ $ticket->assignee?->name ?? 'Unassigned' }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($ticket->priority) }}</span></td>
                            <td><span class="badge badge-admin badge-active">{{ ucfirst($ticket->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.tickets.show', $ticket) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No tickets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $tickets])
    </div>
@endsection
