@extends('layouts.admin')

@section('title', 'Ticket detail')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $ticket->subject }}</h1>
            <p class="page-subtitle mb-0">{{ $ticket->public_id }} · {{ ucfirst($ticket->status) }} · @include('admin.partials.person', ['personName' => $ticket->user?->name, 'profileId' => $ticket->user?->lawyerProfile?->id, 'clientId' => $ticket->user?->account_type === 'customer' ? $ticket->user?->public_id : null])</p>
        </div>
        <a href="{{ route('admin.tickets.index') }}" class="btn btn-light border">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card">
                <div class="admin-card-header"><h5>Conversation</h5></div>
                <div class="p-3">
                    @forelse ($ticket->messages as $message)
                        <div class="border rounded p-3 mb-2 {{ $message->is_internal ? 'bg-light' : '' }}">
                            <div class="d-flex justify-content-between">
                                <strong>{{ $message->sender?->name ?? 'Unknown' }}</strong>
                                <small class="text-muted">{{ $message->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</small>
                            </div>
                            @if ($message->is_internal)
                                <span class="badge badge-admin badge-warning mt-1">Internal note</span>
                            @endif
                            <p class="mb-0 mt-2">{{ $message->body }}</p>
                        </div>
                    @empty
                        <p class="text-muted">No messages yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3">Assign ticket</h6>
                <form method="POST" action="{{ route('admin.tickets.assign', $ticket) }}">
                    @csrf
                    <select class="form-select mb-2" name="assignee_id" required>
                        <option value="">Choose agent…</option>
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->id }}" @selected((string) $ticket->assignee_id === (string) $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-navy w-100">Assign</button>
                </form>
            </div>

            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3">Reply</h6>
                <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}">
                    @csrf
                    <textarea class="form-control mb-2" name="body" rows="4" required></textarea>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_internal" id="is_internal" value="1">
                        <label class="form-check-label" for="is_internal">Internal note</label>
                    </div>
                    <button class="btn btn-gold w-100">Send reply</button>
                </form>
            </div>

            @if (! in_array($ticket->status, ['resolved', 'closed'], true))
                <div class="admin-card p-3">
                    <form method="POST" action="{{ route('admin.tickets.close', $ticket) }}">
                        @csrf
                        <button class="btn btn-outline-danger w-100" data-confirm="Close this ticket?">Close ticket</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
