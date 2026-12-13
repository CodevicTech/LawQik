@extends('layouts.admin')

@section('title', 'AI credit packages')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">AI credit packages</h1>
            <p class="page-subtitle mb-0">Credits are non-withdrawable service credits used only by the AI Lawyer.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.ai-credits.usage') }}" class="btn btn-outline-navy"><i class="bi bi-graph-up me-2"></i> Usage report</a>
            <a href="{{ route('admin.ai-credits.create') }}" class="btn btn-gold"><i class="bi bi-plus-lg me-2"></i> Add package</a>
        </div>
    </div>

    <div class="admin-card">
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Credits</th>
                        <th>Price</th>
                        <th>Validity</th>
                        <th>Order</th>
                        <th>Active</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($packages as $packageModel)
                        <tr>
                            <td>{{ $packageModel->code }}</td>
                            <td>{{ $packageModel->name }}</td>
                            <td>{{ $packageModel->credits }}</td>
                            <td>₹{{ number_format((int) $packageModel->price_minor / 100, 2) }}</td>
                            <td>{{ $packageModel->validity_days ? $packageModel->validity_days.' days' : 'No expiry' }}</td>
                            <td>{{ $packageModel->sort_order }}</td>
                            <td><span class="badge badge-admin {{ $packageModel->is_active ? 'badge-active' : 'badge-muted' }}">{{ $packageModel->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.ai-credits.edit', $packageModel) }}" class="btn btn-sm btn-outline-navy"><i class="bi bi-pencil"></i></a>
                                <form class="d-inline" method="POST" action="{{ route('admin.ai-credits.destroy', $packageModel) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" data-confirm="Deactivate this package?"><i class="bi bi-power"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No AI credit packages configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $packages])
    </div>
@endsection
