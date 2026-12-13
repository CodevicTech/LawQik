@extends('layouts.admin')

@section('title', 'Edit admin user')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $user->name }}</h1>
        <p class="page-subtitle mb-0">{{ $user->email }} · Manage role assignments</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ route('admin.admin-users.roles', $user) }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="roles">Roles</label>
                <select class="form-select" id="roles" name="roles[]" multiple size="6" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}" @selected($user->roles->contains('id', $role->id))>{{ $role->display_name ?? $role->name }} ({{ $role->name }})</option>
                    @endforeach
                </select>
                <div class="form-text">Hold Ctrl/Cmd to select multiple roles.</div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-gold">Save roles</button>
                <a href="{{ route('admin.admin-users.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
