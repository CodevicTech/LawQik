@extends('layouts.admin')

@section('title', ($packageModel ? 'Edit' : 'Add').' AI credit package')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $packageModel ? 'Edit' : 'Add' }} AI credit package</h1>
        <p class="page-subtitle mb-0">Prices are server-side only; customers never submit amounts.</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ $packageModel ? route('admin.ai-credits.update', $packageModel) : route('admin.ai-credits.store') }}">
            @csrf
            @if ($packageModel)
                @method('PUT')
            @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="code">Code</label>
                    <input class="form-control text-uppercase" id="code" name="code" value="{{ old('code', $packageModel?->code) }}" maxlength="40" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="name">Name</label>
                    <input class="form-control" id="name" name="name" value="{{ old('name', $packageModel?->name) }}" required>
                </div>

                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="3">{{ old('description', $packageModel?->description) }}</textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="credits">Credits</label>
                    <input class="form-control" type="number" min="1" id="credits" name="credits" value="{{ old('credits', $packageModel?->credits) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="price_minor">Price (₹ minor)</label>
                    <input class="form-control" type="number" min="0" id="price_minor" name="price_minor" value="{{ old('price_minor', $packageModel?->price_minor) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="currency">Currency</label>
                    <input class="form-control" id="currency" name="currency" value="{{ old('currency', $packageModel?->currency ?? 'INR') }}" maxlength="3" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="validity_days">Validity (days)</label>
                    <input class="form-control" type="number" min="1" id="validity_days" name="validity_days" value="{{ old('validity_days', $packageModel?->validity_days) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input class="form-control" type="number" min="0" id="sort_order" name="sort_order" value="{{ old('sort_order', $packageModel?->sort_order ?? 0) }}">
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked((bool) old('is_active', $packageModel?->is_active ?? true))>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">{{ $packageModel ? 'Save changes' : 'Create package' }}</button>
                <a href="{{ route('admin.ai-credits.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
