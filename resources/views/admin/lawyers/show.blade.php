@extends('layouts.admin')

@section('title', 'Lawyer detail')

@section('content')
    @php
        $ist = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' : '—';
        $label = fn ($value) => str($value ?? 'Unknown')->replace('_', ' ')->headline();
        $money = fn ($amount, $currency = 'INR') => ($currency === 'INR' ? '₹' : $currency.' ').number_format($amount / 100, 2);
        $orderRoutes = ['consultations' => 'admin.consultations.show', 'Written advice' => 'admin.written-advice.show',
            'Document analysis' => 'admin.document-analysis.show', 'Drafting' => 'admin.drafting.show'];
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div class="d-flex align-items-center gap-3">
            @include('admin.partials.profile-avatar', ['account' => $lawyer->user, 'name' => $lawyer->display_name])
            <div>
                <h1 class="page-title h3 mb-1">{{ $lawyer->display_name }}</h1>
                <p class="page-subtitle mb-0">{{ $lawyer->user?->email }} · {{ $lawyer->user?->phone_e164 ?? 'No phone' }}</p>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.lawyers.edit', $lawyer) }}" class="btn btn-outline-navy"><i class="bi bi-pencil me-1"></i> Edit profile</a>
            <a href="{{ route('admin.lawyers.index') }}" class="btn btn-light border">Back</a>
        </div>
    </div>

    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Lawyer details">
        <a class="btn btn-light border" href="#profile">Profile</a>
        <a class="btn btn-light border" href="#services">Services and requests</a>
        <a class="btn btn-light border" href="#orders">Orders and offers</a>
        <a class="btn btn-light border" href="#finances">Wallet and payments</a>
        <a class="btn btn-light border" href="#reviews">Reviews and ratings</a>
    </nav>

    @if(auth()->user()->hasRole('admin'))
        @php($disabled = in_array($lawyer->user?->status, ['suspended', 'banned'], true))
        <div class="admin-card p-3 mb-3 d-flex flex-wrap gap-2 align-items-center">
            <strong class="me-auto">Account {{ $disabled ? 'disabled' : ($lawyer->user?->status ?? 'unknown') }}</strong>
            <form method="post" action="{{ route('admin.lawyers.account-status', $lawyer) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="active" value="{{ $disabled ? 1 : 0 }}">
                <button class="btn btn-outline-navy">{{ $disabled ? 'Enable lawyer' : 'Disable lawyer' }}</button>
            </form>
            <form method="post" action="{{ route('admin.lawyers.destroy', $lawyer) }}">
                @csrf
                @method('DELETE')
                <button class="btn btn-outline-danger" data-confirm="Delete this lawyer profile and revoke access? Order and payment history will be kept.">Delete lawyer</button>
            </form>
        </div>
    @endif

    <div class="row g-3 mb-4" id="profile">
        <div class="col-lg-8">
            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Professional details</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <tbody>
                            <tr><th>Account name</th><td>{{ $lawyer->user?->name ?? '—' }}</td></tr>
                            <tr><th>Username</th><td>{{ $lawyer->user?->username ?? '—' }}</td></tr>
                            <tr><th>Public phone</th><td>{{ $lawyer->public_phone ?? '—' }}</td></tr>
                            <tr><th>Last active</th><td>{{ $ist($lawyer->user?->last_active_at) }}</td></tr>
                            <tr><th>Last login</th><td>{{ $ist($lawyer->user?->last_login_at) }}</td></tr>
                            <tr><th>Last presence heartbeat</th><td>{{ $ist($lawyer->presence?->last_seen_at) }}</td></tr>
                            <tr><th>Reported presence</th><td>{{ $label($lawyer->presence?->status ?? 'offline') }}</td></tr>
                            <tr><th>Registration</th><td>{{ $ist($lawyer->user?->created_at) }}</td></tr>
                            <tr><th>Approved on</th><td>{{ $ist($lawyer->approved_at) }}</td></tr>
                            <tr><th>Courts</th><td>{{ implode(', ', array_map('ucfirst', $lawyer->practice_courts ?? [])) ?: '—' }}{{ $lawyer->high_court ? ' · '.$lawyer->high_court : '' }}{{ $lawyer->courtDistrict ? ' · '.$lawyer->courtDistrict->name : '' }}</td></tr>
                            <tr><th>Biography</th><td class="text-break">{{ $lawyer->bio ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Bar registration</th><td>{{ $lawyer->bar_registration_number ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Bar council</th><td>{{ $lawyer->bar_council ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Enrollment year</th><td>{{ $lawyer->enrollment_year ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Experience</th><td>{{ $lawyer->experience_years ?? 0 }} years</td></tr>
                            <tr><th class="text-muted">Practice location</th><td>{{ $lawyer->practiceState?->name ?? '—' }}, {{ $lawyer->practiceCity?->name ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Consultations</th><td><a href="{{ route('admin.consultations.index', ['lawyer_profile_id' => $lawyer->id]) }}">{{ $lawyer->consultations_count }} · View history</a></td></tr>
                            <tr><th class="text-muted">Average rating</th><td>{{ $lawyer->average_rating ?? '—' }}</td></tr>
                            <tr><th class="text-muted">Available wallet</th><td>₹{{ number_format(($lawyer->wallet?->available_minor ?? 0) / 100, 2) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card mb-3">
                <div class="admin-card-header"><h5>Expertise &amp; languages</h5></div>
                <div class="p-3">
                    @forelse ($lawyer->expertise as $item)
                        <span class="badge badge-admin badge-info me-1 mb-1">{{ $item->subcategory?->name ?? '—' }}</span>
                    @empty
                        <p class="text-muted small mb-2">No expertise recorded.</p>
                    @endforelse
                    <hr>
                    @forelse ($lawyer->languages as $language)
                        <span class="badge badge-admin badge-active me-1 mb-1">{{ $language->language?->name ?? $language->language_code }}</span>
                    @empty
                        <p class="text-muted small mb-0">No languages recorded.</p>
                    @endforelse
                </div>
            </div>

            <div class="admin-card">
                <div class="admin-card-header"><h5>Verification documents</h5></div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead><tr><th>Type</th><th>Number</th><th>Status</th><th>Expires</th></tr></thead>
                        <tbody>
                            @forelse ($lawyer->verificationDocuments as $document)
                                <tr>
                                    <td>{{ str_replace('_', ' ', ucfirst($document->document_type)) }}</td>
                                    <td>{{ $document->document_number_enc ? 'Encrypted on file' : '—' }}</td>
                                    <td><span class="badge badge-admin badge-info">{{ ucfirst($document->status) }}</span></td>
                                    <td>{{ $document->expires_on?->format('d M Y') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="admin-empty">No documents submitted.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="admin-card p-3 mb-3">
                <h6 class="fw-bold mb-3">Verification decision</h6>
                <p class="small text-muted">Current: <strong>{{ str_replace('_', ' ', $lawyer->verification_status) }}</strong></p>
                <form method="POST" action="{{ route('admin.lawyers.review', $lawyer) }}">
                    @csrf
                    <select class="form-select mb-2" name="decision" required>
                        @foreach (['approve', 'reject', 'needs_correction', 'suspend', 'restore', 'revoke'] as $decision)
                            <option value="{{ $decision }}">{{ str_replace('_', ' ', ucfirst($decision)) }}</option>
                        @endforeach
                    </select>
                    <textarea class="form-control mb-3" name="notes" rows="3" placeholder="Review notes"></textarea>
                    <button class="btn btn-gold w-100" data-confirm="Record this verification decision?">Submit decision</button>
                </form>
            </div>

            <div class="admin-card p-3">
                <h6 class="fw-bold mb-3">Availability controls</h6>
                <p class="small text-muted">Instant consultation intake is {{ $lawyer->accepts_instant ? 'enabled' : 'disabled' }}.</p>
                <form method="POST" action="{{ route('admin.lawyers.instant', $lawyer) }}">
                    @csrf
                    <button class="btn btn-outline-navy w-100" data-confirm="Toggle instant consultation availability?">
                        {{ $lawyer->accepts_instant ? 'Disable instant' : 'Enable instant' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
    @include('admin.lawyers.activity')
@endsection
