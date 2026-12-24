@extends('layouts.admin')
@section('title', 'Paid orders')
@section('content')
<h1 class="page-title h3 mb-1">Paid orders</h1>
<p class="page-subtitle mb-3">Manage paid consultations and service orders.</p>
<a class="btn btn-outline-navy mb-3" href="{{ route('admin.paid-orders.index', ['callbacks' => 1]) }}">Pending business callbacks</a>
<div class="admin-card">
    <form class="admin-filter-bar" method="get">
        @if (request()->boolean('callbacks'))
            <input type="hidden" name="callbacks" value="1">
        @endif
        <div><label class="form-label" for="q">Search</label><input class="form-control" name="q" id="q" value="{{ $search }}" placeholder="Customer or order reference"></div>
        <div><label class="form-label" for="status">Payment status</label><select class="form-select" name="status" id="status"><option value="">All</option>@foreach($statuses as $option)<option value="{{ $option }}" @selected($status === $option)>{{ Str::headline($option) }}</option>@endforeach</select></div>
        <div class="align-self-end"><button class="btn btn-outline-navy">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>Order</th><th>Client</th><th>Lawyer</th><th>Order status</th><th>Payment</th><th></th></tr></thead>
            <tbody>
            @forelse ($payments as $payment)
                @php
                    $consultation = $payment->consultation;
                    $order = $payment->serviceOrder;
                    $lawyer = $consultation?->lawyerProfile?->display_name
                        ?? $order?->writtenAdviceOrder?->lawyerProfile?->display_name
                        ?? $order?->draftingOrder?->lawyer?->name
                        ?? $order?->documentAnalysisOrder?->lawyer?->name;
                @endphp
                <tr>
                    <td>{{ $consultation?->consultationType?->name ?? Str::headline($order?->service_type ?? 'Order') }}<small class="d-block text-muted"><a href="{{ route('admin.paid-orders.show',$payment) }}">{{ $consultation?->public_id ?? $order?->public_id }}</a></small></td>
                    <td>@include('admin.partials.person', ['personName' => $payment->customer?->name ?? '—', 'clientId' => $payment->customer?->public_id, 'profileId' => null])</td>
                    <td>@include('admin.partials.person', ['personName' => $lawyer ?? '—', 'profileId' => $consultation?->lawyerProfile?->id ?? $order?->writtenAdviceOrder?->lawyerProfile?->id ?? $order?->draftingOrder?->lawyer?->lawyerProfile?->id ?? $order?->documentAnalysisOrder?->lawyer?->lawyerProfile?->id])</td>
                    <td>{{ data_get($consultation?->metadata, 'business_callback_pending') ? 'Business callback pending' : Str::headline($consultation?->status ?? $order?->status ?? 'Unknown') }}</td>
                    <td>{{ $payment->currency }} {{ number_format($payment->total_minor / 100, 2) }}<small class="d-block text-muted">{{ Str::headline($payment->status) }}</small></td>
                    <td><a class="btn btn-sm btn-outline-navy" href="{{ route('admin.paid-orders.show', $payment) }}">Manage</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="admin-empty">No matching paid orders.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['paginator' => $payments])
</div>
@endsection
