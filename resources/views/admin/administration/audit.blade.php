@extends('layouts.admin')

@section('title', 'Audit logs')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Audit logs</h1>
        <p class="page-subtitle mb-0">Immutable record of administrative and system actions.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.audit-logs.index') }}">
            <div>
                <label class="form-label small" for="action">Action</label>
                <input id="action" name="action" type="search" class="form-control" value="{{ $action }}" placeholder="e.g. user.status">
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Created</th><th>Action</th><th>Actor</th><th>Subject</th><th>IP</th><th class="text-end">Changes</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                            <td><span class="badge badge-admin badge-info">{{ $log->action }}</span></td>
                            <td>#{{ $log->actor_id ?? 'system' }}</td>
                            <td>{{ class_basename($log->subject_type ?? '') }} #{{ $log->subject_id ?? '—' }}</td>
                            <td>{{ $log->ip ?? '—' }}</td>
                            <td class="text-end">
                                @if ($log->before || $log->after)
                                    <button class="btn btn-sm btn-outline-navy" type="button" data-bs-toggle="collapse" data-bs-target="#audit-{{ $log->id }}">View</button>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                        @if ($log->before || $log->after)
                            <tr class="collapse" id="audit-{{ $log->id }}">
                                <td colspan="6">
                                    <div class="row g-3">
                                        <div class="col-md-6"><strong class="small">Before</strong><pre class="small bg-light p-2 rounded">{{ json_encode($log->before, JSON_PRETTY_PRINT) }}</pre></div>
                                        <div class="col-md-6"><strong class="small">After</strong><pre class="small bg-light p-2 rounded">{{ json_encode($log->after, JSON_PRETTY_PRINT) }}</pre></div>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="6" class="admin-empty">No audit logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $logs])
    </div>
@endsection
