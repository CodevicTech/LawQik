@extends('layouts.admin')

@section('title', 'Lawyer earnings')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Lawyer earnings</h1>
        <p class="page-subtitle mb-0">Wallet balances, gross earnings, deductions, pending settlement and disputes.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.earnings.index') }}">
            <div>
                <label class="form-label small" for="q">Search lawyer</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Display name">
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr>
                    <th>Lawyer</th>
                    <th>Gross consultation amount</th>
                    <th>Platform commission</th>
                    <th>Gateway / tax deductions</th>
                    <th>Net earnings</th>
                    <th>Pending settlement</th>
                    <th>Disputed / held</th>
                    <th>Available withdrawal balance</th>
                    <th>Lifetime earned</th>
                    <th>Updated</th>
                </tr></thead>
                <tbody>
                    @forelse ($wallets as $wallet)
                        @php($breakdown = $breakdowns[$wallet->lawyer_profile_id] ?? [])
                        <tr>
                            <td class="fw-semibold">@include('admin.partials.person', ['personName' => $wallet->lawyerProfile?->display_name ?? '—', 'profileId' => $wallet->lawyerProfile?->id])</td>
                            <td>₹{{ number_format(($breakdown['gross_minor'] ?? 0) / 100, 2) }}</td>
                            <td>₹{{ number_format(($breakdown['platform_commission_minor'] ?? 0) / 100, 2) }}</td>
                            <td>₹{{ number_format((($breakdown['gateway_fee_minor'] ?? 0) + ($breakdown['tax_minor'] ?? 0) + ($breakdown['refunded_minor'] ?? 0)) / 100, 2) }}</td>
                            <td>₹{{ number_format(($breakdown['net_earnings_minor'] ?? 0) / 100, 2) }}</td>
                            <td>₹{{ number_format(($breakdown['pending_settlement_minor'] ?? 0) / 100, 2) }}</td>
                            <td>₹{{ number_format(($breakdown['disputed_held_minor'] ?? 0) / 100, 2) }}</td>
                            <td>₹{{ number_format($wallet->available_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($wallet->lifetime_earned_minor / 100, 2) }}</td>
                            <td>{{ $wallet->updated_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="admin-empty">No lawyer wallets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $wallets])
    </div>
@endsection
