@extends('layouts.admin')

@section('title', 'Platform settings')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Platform settings</h1>
        <p class="page-subtitle mb-0">Manage global platform configuration. Values are JSON or plain text.</p>
    </div>

    <div class="row g-3">
        @forelse ($settings as $setting)
            <div class="col-lg-6">
                <div class="admin-card p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="mb-1">{{ $setting->key }}</h5>
                            <p class="small text-muted mb-0">{{ $setting->description ?? 'No description' }}</p>
                        </div>
                        @if ($setting->is_public)
                            <span class="badge badge-admin badge-active">Public</span>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('admin.settings.update', $setting->key) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label class="form-label" for="value-{{ $loop->index }}">Value</label>
                            <textarea class="form-control font-monospace" id="value-{{ $loop->index }}" name="value" rows="4" required>{{ is_array($setting->value) ? json_encode($setting->value, JSON_PRETTY_PRINT) : $setting->value }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="description-{{ $loop->index }}">Description</label>
                            <input class="form-control" id="description-{{ $loop->index }}" name="description" value="{{ $setting->description }}">
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_public" id="public-{{ $loop->index }}" value="1" @checked($setting->is_public)>
                            <label class="form-check-label" for="public-{{ $loop->index }}">Visible to API clients</label>
                        </div>
                        <button class="btn btn-gold">Save setting</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="admin-card admin-empty">No settings configured yet.</div></div>
        @endforelse
    </div>
@endsection
