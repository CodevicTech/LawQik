@extends('layouts.admin')

@section('title', $config['title'])

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $config['title'] }}</h1>
            <p class="page-subtitle mb-0">Maintain the reference catalog used across the marketplace.</p>
        </div>
        <a href="{{ route('admin.'.$config['resource'].'.create') }}" class="btn btn-gold">
            <i class="bi bi-plus-lg me-2"></i> Add {{ $config['singular'] }}
        </a>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.'.$config['resource'].'.index') }}">
            <div>
                <label class="form-label small" for="q">Search by name</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Search…">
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
                                    if (str_ends_with($key, '_id')) {
                                        $relation = explode('_', $key)[0];
                                        if ($record->relationLoaded($relation) && $record->{$relation}) {
                                            $value = $record->{$relation}->name ?? $record->{$relation}->display_name ?? $value;
                                        }
                                    }
                                    if (is_bool($value)) {
                                        $value = $value ? 'Yes' : 'No';
                                    }
                                @endphp
                                <td>{{ $value ?? '—' }}</td>
                            @endforeach
                            <td class="text-end">
                                <a href="{{ route('admin.'.$config['resource'].'.edit', $record) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                <form class="d-inline" method="POST" action="{{ route('admin.'.$config['resource'].'.destroy', $record) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Remove this {{ $config['singular'] }}?"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($config['columns']) + 1 }}" class="admin-empty">No records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $records])
    </div>
@endsection
