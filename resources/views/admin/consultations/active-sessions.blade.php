@extends('layouts.admin')

@section('title', 'Active sessions')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h1 class="page-title h3 mb-1">Active sessions</h1>
            <p class="page-subtitle mb-0">Consultations waiting to start or in progress.</p>
        </div>
        <a href="{{ request()->fullUrl() }}" class="btn btn-outline-navy">Refresh</a>
    </div>
    <div class="admin-card table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Booking</th><th>Mode</th><th>Status</th><th>Connected at</th></tr></thead>
            <tbody>
                @forelse ($sessions as $session)
                    @php($call = $session->callSessions->first())
                    <tr>
                        <td><a href="{{ route('admin.consultations.show', $session->public_id) }}">{{ $session->public_id }}</a></td>
                        <td>{{ $session->consultationType?->name ?? 'Consultation' }}</td>
                        <td>{{ $call ? ucfirst($call->status) : ($session->status === 'accepted' ? 'Waiting to start' : 'In progress') }}</td>
                        <td>{{ $call?->connected_at?->timezone('Asia/Kolkata')->format('d M Y, g:i a') ?? '—' }}@if($call?->connected_at) IST @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center py-4">No active sessions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $sessions->links() }}</div>
@endsection
