@extends('layouts.admin')

@section('title', 'Roles & permissions')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Roles &amp; permissions</h1>
        <p class="page-subtitle mb-0">Assign granular permissions to each privileged role.</p>
    </div>

    <div class="row g-3">
        @foreach ($roles as $role)
            <div class="col-lg-6">
                <div class="admin-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">{{ $role->display_name ?? $role->name }}</h5>
                        @if ($role->is_system)
                            <span class="badge badge-admin badge-active">System</span>
                        @endif
                    </div>
                    <p class="small text-muted">{{ $role->description ?? 'No description' }}</p>
                    <form method="POST" action="{{ route('admin.roles.permissions', $role) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3" style="max-height: 220px; overflow-y: auto;">
                            @forelse ($permissions as $permission)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" id="perm-{{ $role->id }}-{{ $permission->id }}" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))>
                                    <label class="form-check-label small" for="perm-{{ $role->id }}-{{ $permission->id }}">
                                        <span class="badge badge-admin badge-info">{{ $permission->group }}</span> {{ $permission->name }}
                                    </label>
                                </div>
                            @empty
                                <p class="text-muted small">No permissions configured.</p>
                            @endforelse
                        </div>
                        <button class="btn btn-outline-navy">Save permissions</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
@endsection
