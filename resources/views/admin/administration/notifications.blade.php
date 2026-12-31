@extends('layouts.admin')

@section('title', 'Notifications')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Notifications</h1>
        <p class="page-subtitle mb-0">Review delivery activity and send platform announcements.</p>
    </div>

    <div class="admin-card p-4 mb-4">
        <h5 class="mb-3">Send a notification</h5>
        <form method="get" class="input-group mb-3">
            <input class="form-control" name="recipient" placeholder="Find a recipient by name, email or phone" value="{{ request('recipient') }}" maxlength="100">
            <button class="btn btn-outline-navy">Filter recipients</button>
        </form>
        <form method="POST" action="{{ route('admin.notifications.send') }}" class="row g-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label" for="user_id">Recipient</label>
                <select class="form-select" id="user_id" name="user_id" required>
                    <option value="">Choose user…</option>
                    @foreach ($recipients as $recipient)
                        <option value="{{ $recipient->id }}">{{ $recipient->name }} ({{ $recipient->email }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="event_type">Event type</label>
                <input class="form-control" id="event_type" name="event_type" value="admin.announcement" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="title">Title</label>
                <input class="form-control" id="title" name="title" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="body">Message</label>
                <input class="form-control" id="body" name="body" required>
            </div>
            <div class="col-12"><label class="form-label" for="notification-channel">Delivery channel</label>
                <select class="form-select mb-3" name="channel" id="notification-channel">
                    <option value="in_app">In-app notification</option>
                    <option value="email">Email · verified addresses only</option>
                    <option value="push">Google push notification</option>
                </select>
                <button class="btn btn-gold">Send notification</button></div>
        </form>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.notifications.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['queued', 'sent', 'read', 'failed'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Recipient</th><th>Event</th><th>Title</th><th>Channel</th><th>Status</th><th>Created</th></tr></thead>
                <tbody>
                    @forelse ($notifications as $notification)
                        <tr>
                            <td>{{ $notification->user?->name ?? '—' }}</td>
                            <td>{{ $notification->event_type }}</td>
                            <td>{{ $notification->title }}</td>
                            <td>{{ $notification->channel }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($notification->status) }}</span></td>
                            <td>{{ $notification->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="admin-empty">No notifications found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $notifications])
    </div>
@endsection
