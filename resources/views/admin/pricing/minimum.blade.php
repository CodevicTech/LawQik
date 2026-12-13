@extends('layouts.admin')

@section('title', 'Chat minimum price')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Chat minimum price</h1>
        <p class="page-subtitle mb-0">Chat prices set by administrators or lawyers below this base amount are rejected before tax or commission.</p>
    </div>

    <div class="row">
        <div class="col-lg-6">
            <div class="admin-card p-4">
                <form method="POST" action="{{ route('admin.pricing.minimum.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label" for="amount_minor">Minimum base price (paise)</label>
                        <input class="form-control" id="amount_minor" name="amount_minor" type="number" min="0" step="1" max="100000000" value="{{ old('amount_minor', $amountMinor) }}" required>
                        <div class="form-text">Current floor: ₹{{ number_format($amountMinor / 100, 2) }}. Enter 0 to disable the floor.</div>
                    </div>

                    <button class="btn btn-gold">Save minimum price</button>
                    <a href="{{ route('admin.lawyer-price-requests.index') }}" class="btn btn-outline-navy">Review lawyer requests</a>
                </form>
            </div>
        </div>
    </div>
@endsection
