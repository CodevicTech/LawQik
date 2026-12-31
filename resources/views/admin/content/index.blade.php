@extends('layouts.admin')

@section('title', $config['title'])

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $config['title'] }}</h1>
            <p class="page-subtitle mb-0">Manage public marketing and help content.</p>
        </div>
        <a href="{{ route('admin.'.$config['resource'].'.create', request()->only('placement')) }}" class="btn btn-gold">
            <i class="bi bi-plus-lg me-2"></i> Add {{ $config['singular'] }}
        </a>
    </div>

    @if($config['resource'] === 'banners')
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach(['home'=>'Client carousel','lawyer_home'=>'Lawyer home','website_hero'=>'Website main image','website_banner'=>'Website promotions'] as $key=>$title)
                <a class="btn btn-sm {{ request('placement') === $key ? 'btn-gold' : 'btn-outline-navy' }}" href="?placement={{ $key }}">{{ $title }}</a>
            @endforeach
        </div>
        @if(request('placement') === 'website_hero')
            <p>The first active image by sort order is shown with its title and subtitle. The original homepage appears if none are active.</p>
        @endif
    @endif
    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.'.$config['resource'].'.index') }}">
            @if(request()->filled('placement'))<input type="hidden" name="placement" value="{{ request('placement') }}">@endif
            <div>
                <label class="form-label small" for="q">Search</label>
                <input id="q" name="q" type="search" class="form-control" value="{{ $search }}" placeholder="Search {{ $config['title'] }}">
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
                                    if ($key === 'discount_value') {
                                        $value = $record->discount_type === 'percent'
                                            ? number_format($value>100 ? $value/100 : $value, 2).'%'
                                            : '₹'.number_format(((int) $value) / 100, 2);
                                    } elseif (is_bool($value)) {
                                        $value = $value ? 'Yes' : 'No';
                                    } elseif ($value instanceof \Carbon\CarbonInterface) {
                                        $value = $value->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T');
                                    }
                                @endphp
                                <td>
                                    @if($key === 'title' && $config['resource'] === 'banners')
                                        <a href="{{ route('admin.banners.edit', $record) }}"><img src="{{ $record->image_url }}" width="120" height="64" style="object-fit:cover;border-radius:8px" alt="Edit banner"></a>
                                    @endif
                                    {{ $value ?? '—' }}
                                </td>
                            @endforeach
                            <td class="text-end">
                                <a href="{{ route('admin.'.$config['resource'].'.edit', $record) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                @if ($config['resource'] === 'offers')
                                    <a href="{{ route('admin.offers.redemptions', $record) }}" class="btn btn-sm btn-outline-navy" title="Redemptions"><i class="bi bi-receipt"></i></a>
                                @endif
                                <form class="d-inline" method="POST" action="{{ route('admin.'.$config['resource'].'.destroy', $record) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this {{ $config['singular'] }}?"><i class="bi bi-trash"></i></button>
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
