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
    <button class="btn btn-gold mt-3 align-self-start">Save base session prices</button>
</form>
@endsection
