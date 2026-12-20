@extends('layouts.admin')

@section('title', 'Service fees')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Service fees</h1>
            <p class="page-subtitle mb-0">Manage written advice fees and create services clients can book in the app.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.service-fees.create') }}" class="btn btn-outline-navy">Add service</a>
            <a href="{{ route('admin.service-fees.create', ['drafting' => 1]) }}" class="btn btn-gold">
                <i class="bi bi-plus-lg me-2"></i> Add drafting option
            </a>
        </div>
    </div>

    <div class="alert alert-info small">
        <i class="bi bi-info-circle me-2"></i> Scope resolution: subcategory fee first, then category fee, then the global fee. Follow-up limits are enforced on the backend and may only be 2 or 3.
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.service-fees.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Title or service type">
            </div>
            <div>
                <label class="form-label small" for="service_type">Service</label>
                <select id="service_type" name="service_type" class="form-select">
                    <option value="">All services</option>
                    @foreach (['written_advice', 'custom_service'] as $option)
                        <option value="{{ $option }}" @selected($serviceType === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Scope</th>
                        <th>Title</th>
                        <th>Price</th>
                        <th>Commission / payout</th>
                        <th>Follow-ups</th>
                        <th>Deadlines</th>
                        <th>Active</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($fees as $fee)
                        <tr>
                            <td>{{ str_replace('_', ' ', ucfirst($fee->service_type)) }}</td>
                            <td>
                                @if ($fee->subcategory)
                                    Subcategory: {{ $fee->subcategory->name }}
                                @elseif ($fee->category)
                                    Category: {{ $fee->category->name }}
                                @else
                                    Global
                                @endif
                            </td>
                            <td>{{ $fee->title }}</td>
                            <td>₹{{ number_format((int) $fee->amount_minor / 100, 2) }} <span class="small text-muted">+ tax ₹{{ number_format((int) $fee->tax_minor / 100, 2) }}</span></td>
                            <td>₹{{ number_format((int) $fee->platform_commission_minor / 100, 2) }} / ₹{{ number_format((int) $fee->lawyer_payout_minor / 100, 2) }}</td>
                            <td>{{ $fee->followup_limit }}</td>
                            <td class="small">
                                Respond: {{ $fee->response_deadline_hours }}h<br>
                                Deliver: {{ $fee->delivery_deadline_hours }}h
                            </td>
                            <td><span class="badge badge-admin {{ $fee->is_active ? 'badge-active' : 'badge-muted' }}">{{ $fee->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.service-fees.edit', $fee) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                <form class="d-inline" method="POST" action="{{ route('admin.service-fees.destroy', $fee) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Deactivate this service fee?"><i class="bi bi-power"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="admin-empty">No service fees configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $fees])
    </div>
@endsection
