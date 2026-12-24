@extends('layouts.admin')

@section('title', 'Lawyer service requests')

@section('content')
    <h1 class="page-title h3">Lawyer service requests</h1>
    <p>Approval activates the required practice area on the lawyer’s profile and enables the requested service.</p>
    @foreach ($errors->all() as $error)
        <div class="alert alert-danger">{{ $error }}</div>
    @endforeach
    @forelse ($requests as $row)
        <div class="admin-card p-3 mb-3">
            <h2 class="h6">{{ $services[$row->service_key]['title'] ?? 'Unavailable service' }}</h2>
            <p>@include('admin.partials.person', ['personName' => $row->lawyerProfile->display_name, 'profileId' => $row->lawyerProfile?->id]) · {{ ucfirst($row->status) }} · {{ $row->updated_at }}</p>
            @if ($row->reason)
                <p>{{ $row->reason }}</p>
            @endif
            @if ($row->status === 'pending')
                <form method="POST" action="{{ route('admin.lawyer-service-requests.review', $row) }}">
                    @csrf
                    <label class="form-label" for="reason-{{ $row->id }}">Reason (required to reject)</label>
                    <textarea class="form-control mb-2" id="reason-{{ $row->id }}" name="reason" maxlength="2000" rows="2"></textarea>
                    <button class="btn btn-primary" name="decision" value="approved" @disabled(!$services[$row->service_key])>Approve</button>
                    <button class="btn btn-outline-danger" name="decision" value="rejected">Reject</button>
                </form>
            @endif
        </div>
    @empty
        <p>No lawyer service requests yet.</p>
    @endforelse
    {{ $requests->links() }}
@endsection
