@extends('layouts.admin')

@section('title', 'Coupon redemptions')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $offer->code }} redemptions</h1>
            <p class="page-subtitle mb-0">
                {{ $offer->title }} ·
                {{ $offer->discount_type === 'percent' ? number_format(((int) $offer->discount_value) / 100, 2).'%' : '₹'.number_format(((int) $offer->discount_value) / 100, 2) }}
                · used {{ $offer->used_count }}{{ $offer->usage_limit !== null ? ' of '.$offer->usage_limit : '' }}
            </p>
        </div>
        <a href="{{ route('admin.offers.index') }}" class="btn btn-outline-navy">
            <i class="bi bi-arrow-left me-2"></i> Back to offers
        </a>
    </div>

    <div class="admin-card">
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Payment</th>
                        <th>Original</th>
                        <th>Discount</th>
                        <th>Final</th>
                        <th>Status</th>
                        <th>Redeemed</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($redemptions as $redemption)
                        <tr>
                            <td>{{ $redemption->user?->email ?? '—' }}</td>
                            <td>{{ str_replace('_', ' ', $redemption->service_type) }}</td>
                            <td>{{ $redemption->payment?->public_id ?? '—' }}</td>
                            <td>₹{{ number_format($redemption->original_amount_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($redemption->discount_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($redemption->final_amount_minor / 100, 2) }}</td>
                            <td>{{ ucfirst($redemption->status) }}</td>
                            <td>{{ $redemption->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No redemptions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $redemptions])
    </div>
@endsection
