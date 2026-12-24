@extends('layouts.admin')

@section('title', 'Payments')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Payments</h1>
        <p class="page-subtitle mb-0">Monitor captured revenue and payment lifecycle.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.payments.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Reference, provider ID or email">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending', 'authorized', 'captured', 'failed', 'refunded', 'partially_refunded', 'chargeback'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Reference</th><th>Customer</th><th>Consultation</th><th>Method</th><th>Amount</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td><a href="{{ route('admin.payments.show', $payment) }}">{{ $payment->public_id }}</a></td>
                            <td>@include('admin.partials.person', ['personName' => $payment->customer?->name ?? '—', 'clientId' => $payment->customer?->public_id, 'profileId' => null])</td>
                            <td>@if($payment->consultation)<a href="{{ route('admin.consultations.show',$payment->consultation) }}">{{ $payment->consultation->public_id }}</a>@elseif($payment->service_order_id && auth()->user()->hasRole('admin'))<a href="{{ route('admin.orders.service',$payment->serviceOrder) }}">Service order</a>@else — @endif</td>
                            <td>{{ ucfirst($payment->method ?? '—') }}</td>
                            <td>₹{{ number_format($payment->total_minor / 100, 2) }}</td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $payment->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No payments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $payments])
    </div>
@endsection
