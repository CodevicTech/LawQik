@extends('layouts.admin')

@section('title', 'Payment reconciliation')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Payment reconciliation</h1>
        <p class="page-subtitle mb-0">Captured payments, ledger postings, invoices and withdrawal settlements by period.</p>
    </div>

    <div class="admin-card">
        <div class="table-responsive">
            <table class="admin-table">
                <thead><tr>
                    <th>Period</th>
                    <th>Provider</th>
                    <th>Expected count</th>
                    <th>Actual count</th>
                    <th>Expected amount</th>
                    <th>Actual amount</th>
                    <th>Discrepancies</th>
                    <th>Checked at</th>
                </tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td class="fw-semibold">{{ $record->period?->format('d M Y') ?? $record->period }}</td>
                            <td>{{ $record->provider }}</td>
                            <td>{{ $record->expected_count }}</td>
                            <td>{{ $record->actual_count }}</td>
                            <td>₹{{ number_format($record->expected_amount_minor / 100, 2) }}</td>
                            <td>₹{{ number_format($record->actual_amount_minor / 100, 2) }}</td>
                            <td>
                                @if ($record->has_discrepancy)
                                    <span class="badge badge-admin badge-warning">{{ implode(', ', $record->discrepancies ?? []) }}</span>
                                @else
                                    <span class="badge badge-admin badge-success">Matched</span>
                                @endif
                            </td>
                            <td>{{ $record->checked_at?->copy()->setTimezone('Asia/Kolkata')->format('d M Y, H:i T') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="admin-empty">No reconciliation records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $records])
    </div>
@endsection
