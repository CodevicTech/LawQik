@extends('layouts.admin')

@section('title', 'Document analysis')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Document analysis</h1>
        <p class="page-subtitle mb-0">Paid document reviews and AI-generated analysis results. Raw documents stay in private storage.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.document-analysis.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Reference, customer or lawyer">
            </div>
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['pending_payment', 'processing', 'completed', 'extraction_failed', 'analysis_failed', 'cancelled', 'refunded'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Reference</th><th>Customer</th><th>Advocate review</th><th>Classification</th>
                        <th>Status</th><th>Private report</th><th>Created</th><th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><span class="fw-semibold">{{ $order->public_id }}</span></td>
                            <td>{{ $order->user?->name ?? '—' }}<div class="small text-muted">{{ $order->user?->email }}</div></td>
                            <td>{{ $order->lawyer_review_requested ? ($order->lawyer?->name ?? 'Requested') : 'AI only' }}</td>
                            <td>{{ $order->result?->classification ?? '—' }}</td>
                            <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $order->status) }}</span></td>
                            <td>{{ $order->result?->extracted_text_path ? 'Stored' : '—' }}</td>
                            <td>{{ $order->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td class="text-end"><a href="{{ route('admin.document-analysis.show', $order) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No analyses match the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $orders])
    </div>
@endsection
