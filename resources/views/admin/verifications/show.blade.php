@extends('layouts.admin')

@section('title', 'Review verification')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">{{ $lawyer->display_name }}</h1>
            <p class="page-subtitle mb-0">{{ $lawyer->user?->email }} · Current status: {{ str_replace('_', ' ', $lawyer->verification_status) }}</p>
        </div>
        <a href="{{ route('admin.verifications.index') }}" class="btn btn-light border">Back to queue</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Submitted documents</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Document</th><th>Issued</th><th>Expires</th><th>Status</th><th>Review</th></tr></thead>
                        <tbody>
                            @forelse ($lawyer->verificationDocuments as $document)
                                <tr>
                                    <td>{{ str_replace('_', ' ', ucfirst($document->document_type)) }}</td>
                                    <td>{{ $document->issued_on?->format('d M Y') ?? '—' }}</td>
                                    <td>{{ $document->expires_on?->format('d M Y') ?? '—' }}</td>
                                    <td><span class="badge badge-admin badge-info">{{ ucfirst($document->status) }}</span></td>
                                    <td>
                                        <form class="d-flex gap-1" method="POST" action="{{ route('admin.verifications.document', $document) }}">
                                            @csrf
                                            <select class="form-select form-select-sm" name="status">
                                                @foreach (['pending', 'verified', 'rejected', 'expired'] as $status)
                                                    <option value="{{ $status }}" @selected($document->status === $status)>{{ ucfirst($status) }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-navy" data-confirm="Update this document status?">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="admin-empty">No documents were submitted.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Decision history</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Decision</th><th>From</th><th>To</th><th>Reviewer</th><th>Created</th></tr></thead>
                        <tbody>
                            @forelse ($reviews as $review)
                                <tr>
                                    <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $review->decision) }}</span></td>
                                    <td>{{ str_replace('_', ' ', $review->previous_status ?? '—') }}</td>
                                    <td>{{ str_replace('_', ' ', $review->new_status ?? '—') }}</td>
                                    <td>{{ $review->reviewer?->name ?? 'System' }}</td>
                                    <td>{{ $review->created_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, H:i T') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="admin-empty">No decisions recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3">
                <h6 class="fw-bold mb-3">Verification decision</h6>
                <form method="POST" action="{{ route('admin.verifications.review', $lawyer) }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small" for="decision">Decision</label>
                        <select class="form-select" id="decision" name="decision" required>
                            @foreach (['approve', 'reject', 'needs_correction', 'suspend', 'restore', 'revoke'] as $decision)
                                <option value="{{ $decision }}">{{ str_replace('_', ' ', ucfirst($decision)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small" for="notes">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="4"></textarea>
                    </div>
                    <button class="btn btn-gold w-100" data-confirm="Record this decision?">Submit decision</button>
                </form>
            </div>
        </div>
    </div>
@endsection
