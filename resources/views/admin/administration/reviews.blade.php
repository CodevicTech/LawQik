@extends('layouts.admin')

@section('title', 'Reviews & ratings')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Reviews &amp; ratings</h1>
        <p class="page-subtitle mb-0">Moderate customer feedback before it appears publicly.</p>
    </div>

    <div class="admin-card">
        <form class="admin-filter-bar" method="GET" action="{{ route('admin.reviews.index') }}">
            <div>
                <label class="form-label small" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach (['published', 'pending', 'hidden'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-end"><button class="btn btn-outline-navy w-100" type="submit">Filter</button></div>
        </form>

        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr><th>Consultation</th><th>Customer</th><th>Lawyer</th><th>Rating</th><th>Comment</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    @forelse ($reviews as $review)
                        <tr>
                            <td>{{ $review->consultation?->public_id ?? '—' }}</td>
                            <td>@include('admin.partials.person', ['personName' => $review->customer?->name ?? '—', 'clientId' => $review->customer?->public_id, 'profileId' => null])</td>
                            <td>@include('admin.partials.person', ['personName' => $review->lawyerProfile?->display_name ?? '—', 'profileId' => $review->lawyerProfile?->id])</td>
                            <td><span class="badge badge-admin badge-warning">{{ $review->rating }}/5</span></td>
                            <td>{{ \Illuminate\Support\Str::limit($review->comment, 60) }}</td>
                            <td><span class="badge badge-admin badge-info">{{ ucfirst($review->status) }}</span></td>
                            <td class="text-end">
                                @if ($review->status !== 'hidden')
                                    <form class="d-inline" method="POST" action="{{ route('admin.reviews.moderate', $review) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="hide">
                                        <button class="btn btn-sm btn-outline-danger" data-confirm="Hide this review?"><i class="bi bi-eye-slash"></i></button>
                                    </form>
                                @else
                                    <form class="d-inline" method="POST" action="{{ route('admin.reviews.moderate', $review) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="publish">
                                        <button class="btn btn-sm btn-outline-navy" data-confirm="Publish this review?"><i class="bi bi-eye"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="admin-empty">No reviews found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $reviews])
    </div>
@endsection
