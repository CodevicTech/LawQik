@extends('layouts.admin')

@section('title', 'Admin users & roles')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Admin users &amp; roles</h1>
            <p class="page-subtitle mb-0">Manage privileged staff accounts and role assignments.</p>
        </div>
        <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-navy"><i class="bi bi-shield me-2"></i>Role permissions</a>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.admin-users.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Name or email">
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Name</th><th>Email</th><th>Roles</th><th>Status</th><th>Last login</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td class="fw-semibold">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @foreach ($user->roles as $role)
                                    <span class="badge badge-admin badge-info">{{ $role->name }}</span>
                                @endforeach
                            </td>
                            <td><span class="badge badge-admin badge-active">{{ ucfirst($user->status) }}</span></td>
                            <td>{{ $user->last_login_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td>
                            <td class="text-end"><a href="{{ route('admin.admin-users.show', $user) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="admin-empty">No admin users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $users])
    </div>
@endsection
