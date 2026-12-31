@extends('layouts.admin')

@section('title', 'AI usage report')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">AI usage &amp; cost</h1>
            <p class="page-subtitle mb-0">Successful AI questions consume credits; failed and refused requests never do.</p>
        </div>
        <a href="{{ route('admin.ai-credits.index') }}" class="btn btn-outline-navy"><i class="bi bi-arrow-left me-2"></i> Back to packages</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Requests</span><div class="h4 mb-0">{{ $totals['requests'] }}</div></div></div>
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Successful</span><div class="h4 mb-0">{{ $totals['successful'] }}</div></div></div>
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Failed</span><div class="h4 mb-0">{{ $totals['failed'] }}</div></div></div>
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Refused</span><div class="h4 mb-0">{{ $totals['refused'] }}</div></div></div>
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Tokens</span><div class="h4 mb-0">{{ number_format($totals['tokens']) }}</div></div></div>
        <div class="col-md-2"><div class="admin-card p-3"><span class="small text-muted">Cost</span><div class="h4 mb-0">₹{{ number_format($totals['cost_minor'] / 100, 2) }}</div></div></div>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.ai-credits.usage') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Email, provider or model">
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Provider / model</th>
                        <th>Status</th>
                        <th>Tokens</th>
                        <th>Cost</th>
                        <th>Latency</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td>{{ $log->user?->email ?? '—' }}</td>
                            <td>{{ $log->provider }}<span class="small text-muted d-block">{{ $log->model ?? '—' }}</span></td>
                            <td><span class="badge badge-admin {{ $log->status === 'success' ? 'badge-active' : 'badge-muted' }}">{{ ucfirst($log->status) }}</span></td>
                            <td>{{ number_format((int) $log->prompt_tokens + (int) $log->completion_tokens) }}</td>
                            <td>₹{{ number_format((int) $log->cost_minor / 100, 2) }}</td>
                            <td>{{ $log->latency_ms ? $log->latency_ms.' ms' : '—' }}</td>
                            <td>{{ $log->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No AI usage recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $logs])
    </div>
@endsection
