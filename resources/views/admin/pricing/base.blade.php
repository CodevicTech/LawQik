@extends('layouts.admin')
@section('title', 'Base session prices')
@section('content')
<h1 class="page-title h3 mb-1">Base session prices</h1>
<p class="page-subtitle mb-3">Set the price in rupees before tax. These prices apply when the lawyer has no custom price for the selected session.</p>
<form class="admin-card p-3 p-md-4" method="post" action="{{ route('admin.pricing.base.update') }}">
    @csrf
    @method('PUT')
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>Consultation mode</th>@foreach($durations as $duration)<th>{{ $duration }} minutes</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($modes as $code => $label)
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        @foreach($durations as $duration)
                            @php($package = $packages->get($code.'.'.$duration))
                            <td><input class="form-control" aria-label="{{ $label }}, {{ $duration }} minutes" name="prices[{{ $code }}][{{ $duration }}]" type="number" step="0.01" min="0.01" max="1000000" value="{{ old('prices.'.$code.'.'.$duration, $package ? number_format($package->price_minor / 100, 2, '.', '') : '') }}" required></td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <h2 class="h5 mt-4">Instant lawyer session fees</h2>
    <p class="small">
        Manage the choices on the instant advice form.
        <a href="{{ route('admin.categories.create') }}">Add area of practice</a>
        · <a href="{{ route('admin.subcategories.create') }}">Add expertise</a>
    </p>
    <p>Enter the fee in rupees before tax for automatically assigned lawyers. Leave a field blank to use standard pricing.</p>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>Consultation mode</th>@foreach($durations as $duration)<th>{{ $duration }} minutes</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($modes as $code => $label)
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        @foreach ($durations as $duration)
                            @php($fee = $packages->get($code.'.'.$duration)?->metadata['instant_fee_minor'] ?? null)
                            <td>
                                <input class="form-control" aria-label="Instant {{ $label }}, {{ $duration }} minutes"
                                    name="instant[{{ $code }}][{{ $duration }}]" type="number" step="0.01" min="0.01" max="1000000"
                                    placeholder="Standard" value="{{ old('instant.'.$code.'.'.$duration, $fee === null ? '' : number_format($fee / 100, 2, '.', '')) }}">
                                @error("instant.$code.$duration")<small class="text-danger">{{ $message }}</small>@enderror
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <button class="btn btn-gold mt-3 align-self-start">Save base session prices</button>
</form>
@endsection
