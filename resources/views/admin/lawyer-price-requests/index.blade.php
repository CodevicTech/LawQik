@extends('layouts.admin')

@section('title', 'Lawyer price requests')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Lawyer price requests</h1>
            <p class="page-subtitle mb-0">Review lawyer-requested consulting prices. Approval activates the lawyer-scoped rate for fixed sessions.</p>
        </div>
        <a href="{{ route('admin.lawyer-service-requests.index') }}" class="btn btn-outline-navy">Review service requests</a>
        <a href="{{ route('admin.pricing.minimum') }}" class="btn btn-outline-navy"><i class="bi bi-cash-coin me-2"></i>Chat minimum price</a>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.lawyer-price-requests.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach (['requested', 'approved', 'rejected'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Lawyer</th><th>Mode</th><th>Minutes</th><th>Current</th><th>Requested</th><th>Status</th><th>Requested at</th><th class="text-end">Review</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $priceRequest)
                        <tr>
                            <td class="fw-semibold">@include('admin.partials.person', ['personName' => $priceRequest->lawyerProfile?->display_name ?? '—', 'profileId' => $priceRequest->lawyerProfile?->id])</td>
                            <td>{{ $priceRequest->consultationType?->name ?? $priceRequest->consultation_type_id }}</td>
                            <td>{{ $priceRequest->duration_minutes }}</td>
                            <td>{{ $priceRequest->current_amount_minor === null ? '—' : '₹'.number_format($priceRequest->current_amount_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($priceRequest->requested_amount_minor / 100, 2) }}</td>
                            <td><span class="badge badge-admin badge-{{ $priceRequest->status === 'approved' ? 'active' : ($priceRequest->status === 'rejected' ? 'danger' : 'info') }}">{{ ucfirst($priceRequest->status) }}</span></td>
                            <td>{{ $priceRequest->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td class="text-end">
                                @if ($priceRequest->status === 'requested')
                                    <form class="d-flex gap-1 justify-content-end align-items-center" method="POST" action="{{ route('admin.lawyer-price-requests.review', $priceRequest) }}">
                                        @csrf
                                        <input class="form-control form-control-sm" type="text" name="admin_notes" maxlength="1000" placeholder="Review note" style="width: 150px;">
                                        <button class="btn btn-sm btn-outline-success" name="decision" value="approve">Approve</button>
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">Reject</button>
                                    </form>
                                @else
                                    <span class="small text-muted">{{ $priceRequest->reviewer?->name ?? 'Reviewed' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No price requests found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $requests])
    </div>
@endsection
