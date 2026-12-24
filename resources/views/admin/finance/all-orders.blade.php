@extends('layouts.admin')
@section('title', 'All orders')
@section('content')
    <h1 class="page-title h3 mb-3">{{ request()->boolean('unassigned') ? 'Assign paid orders' : 'All orders' }}</h1>
    <a class="btn btn-outline-navy mb-3" href="?unassigned=1">Waiting for assignment</a>
    <a class="btn btn-outline-danger mb-3" href="?attention=1">Needs attention</a>
    <a class="btn btn-light mb-3" href="?">Show all orders</a>
    <form method="GET" class="admin-card p-3 mb-3">
        @if(request()->boolean('unassigned'))<input type="hidden" name="unassigned" value="1">@endif
        @if(request()->boolean('attention'))<input type="hidden" name="attention" value="1">@endif
        <div class="row g-2 align-items-end">
            <div class="col-md">
                <label class="form-label" for="order-from">From (IST)</label>
                <input class="form-control" id="order-from" type="datetime-local" name="from" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="col-md">
                <label class="form-label" for="order-to">Through (IST)</label>
                <input class="form-control" id="order-to" type="datetime-local" name="to" value="{{ $filters['to'] ?? '' }}">
            </div>
            <div class="col-md">
                <label class="form-label" for="order-type">Service type</label>
                <select class="form-select" id="order-type" name="service">
                    <option value="">All services</option>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected(($filters['service'] ?? '') === $type)>{{ str($type)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md">
                <label class="form-label" for="order-sort">Sort by</label>
                <select class="form-select" id="order-sort" name="sort">
                    @foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'service' => 'Service type'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-primary">Apply</button></div>
        </div>
        @foreach ($errors->all() as $error)
            <p class="text-danger mb-0 mt-2">{{ $error }}</p>
        @endforeach
    </form>
    <div class="admin-card table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Order</th><th>Placed (IST)</th><th>Service</th><th>Customer</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td><a href="{{ route($row->kind === 'consultation' ? 'admin.consultations.show' : 'admin.orders.service', $row->public_id) }}">{{ $row->public_id }}</a>
                        @if(request()->boolean('unassigned'))<a class="btn btn-sm btn-gold" href="{{ route($row->kind === 'consultation' ? 'admin.consultations.show' : 'admin.orders.service',$row->public_id) }}#assign-order">Assign</a>@endif</td>
                        <td>{{ \Carbon\CarbonImmutable::parse($row->created_at)->setTimezone('Asia/Kolkata')->format('d M Y, g:i a') }}</td>
                        <td>{{ $row->service_name ?? str($row->service)->replace('_', ' ')->title() }}</td>
                        <td>@if($row->customer_key)<a href="{{ route('admin.customers.show', $row->customer_key) }}">{{ $row->customer_name }}</a>@else — @endif</td>
                        <td>{{ str($row->status)->replace('_', ' ')->title() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No orders match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
@endsection
