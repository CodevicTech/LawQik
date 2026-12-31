@extends('layouts.admin')

@section('title', $config['title'])

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $config['title'] }}</h1>
            <p class="page-subtitle mb-0">Configure rates by consultation mode, expertise scope and effective date.</p>
        </div>
        <a href="{{ route('admin.'.$config['route'].'.create') }}" class="btn btn-gold">
            <i class="bi bi-plus-lg me-2"></i> Add {{ $config['singular'] }}
        </a>
    </div>

    @if ($config['resource'] === 'prices')
        <div class="alert alert-info small">
            <i class="bi bi-info-circle me-2"></i> Prices are matched by scope, consultation mode and duration. Overlapping active rules are blocked by the database.
        </div>
    @endif

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.'.$config['route'].'.index') }}">
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Scope, code or tax code">
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        @foreach ($config['columns'] as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            @foreach (array_keys($config['columns']) as $key)
                                @php
                                    $value = $record->{$key};
                                    if ($key === 'consultation_type_id') {
                                        $value = $record->consultationType?->name ?? $value;
                                    } elseif (str_ends_with($key, '_minor')) {
                                        $value = '₹'.number_format(((int) $value) / 100, 2);
                                    } elseif ($key === 'rate_bps' || $key === 'refund_rate_bps') {
                                        $value = number_format(((int) $value) / 100, 2).'%';
                                    } elseif (is_bool($value)) {
                                        $value = $value ? 'Yes' : 'No';
                                    } elseif ($value instanceof \Carbon\CarbonInterface) {
                                        $value = $value->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T');
                                    }
                                @endphp
                                <td>{{ $value ?? '—' }}</td>
                            @endforeach
                            <td class="text-end">
                                <a href="{{ route('admin.'.$config['route'].'.edit', $record) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                <form class="d-inline" method="POST" action="{{ route('admin.'.$config['route'].'.destroy', $record) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Deactivate this rule?"><i class="bi bi-power"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($config['columns']) + 1 }}" class="admin-empty">No rules found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $records])
    </div>
@endsection
