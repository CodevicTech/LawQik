@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Operations dashboard</h1>
            <p class="page-subtitle mb-0">Live overview of marketplace activity and platform health.</p>
        </div>
        <a href="{{ url('/admin/reports') }}" class="btn btn-outline-navy">
            <i class="bi bi-download me-2"></i> Export reports
        </a>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['Users', $summary['users'] ?? 0, 'bi-people', 'All registered accounts'],
                ['Lawyers', $summary['lawyers'] ?? 0, 'bi-person-badge', 'Profiles on platform'],
                ['Active consultations', $summary['active_consultations'] ?? 0, 'bi-broadcast', 'Happening now'],
                ['Captured revenue', '₹'.number_format(($summary['captured_payments_minor'] ?? 0) / 100, 2), 'bi-currency-rupee', 'Lifetime, minor units converted'],
                ['Pending verifications', $summary['pending_verifications'] ?? 0, 'bi-shield-exclamation', 'Awaiting review'],
                ['Total consultations', $summary['consultations'] ?? 0, 'bi-chat-square-text', 'All time'],
            ];
        @endphp

        @foreach ($cards as $card)
            <div class="col-12 col-sm-6 col-xl-4">
                <div class="admin-card admin-stat-card">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="stat-label">{{ $card[0] }}</div>
                            <div class="stat-value mt-2">{{ $card[1] }}</div>
                            <small class="text-muted">{{ $card[3] }}</small>
                        </div>
                        <span class="stat-icon"><i class="bi {{ $card[2] }} fs-5"></i></span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-xl-8">
            <div class="admin-card h-100">
                <div class="admin-card-header">
                    <h5>Revenue &amp; consultation trend</h5>
                    <span class="text-muted small">Last six months</span>
                </div>
                <div class="p-3 chart-shell">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="admin-card h-100">
                <div class="admin-card-header">
                    <h5>Consultation mix</h5>
                </div>
                <div class="p-3 chart-shell">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <div class="admin-card">
                <div class="admin-card-header">
                    <h5>Recent consultations</h5>
                    <a href="{{ url('/admin/consultations') }}" class="small text-decoration-none">View all</a>
                </div>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Customer</th>
                                <th>Lawyer</th>
                                <th>Mode</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentConsultations as $consultation)
                                <tr>
                                    <td><a href="{{ route('admin.consultations.show', $consultation) }}">{{ $consultation->public_id }}</a></td>
                                    <td>@include('admin.partials.person', ['personName' => $consultation->customer?->name ?? '—', 'clientId' => $consultation->customer?->public_id, 'profileId' => null])</td>
                                    <td>@include('admin.partials.person', ['personName' => $consultation->lawyerProfile?->display_name ?? 'Unassigned', 'profileId' => $consultation->lawyerProfile?->id])</td>
                                    <td>{{ ucfirst($consultation->mode ?? '—') }}</td>
                                    <td><span class="badge badge-admin badge-info">{{ str_replace('_', ' ', $consultation->status) }}</span></td>
                                    <td>{{ $consultation->created_at?->format('d M, H:i') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="admin-empty">No consultations recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="admin-card">
                <div class="admin-card-header">
                    <h5>Verification queue</h5>
                    <a href="{{ url('/admin/verifications') }}" class="small text-decoration-none">Review</a>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($pendingVerifications as $profile)
                        <div class="list-group-item">
                            <div class="fw-semibold"><a href="{{ route('admin.lawyers.show',$profile) }}">{{ $profile->display_name }}</a></div>
                            <div class="small text-muted">{{ $profile->user?->email }}</div>
                            <span class="badge badge-admin badge-warning mt-2">{{ $profile->verification_status === 'draft' ? 'Pending documents' : 'Pending review' }} · {{ $profile->created_at?->diffForHumans() }}</span>
                        </div>
                    @empty
                        <div class="admin-empty">No pending verification submissions.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        const trendLabels = @json($chartLabels);
        const revenueValues = @json($revenueSeries);
        const consultationValues = @json($consultationSeries);
        const statusLabels = @json($statusBreakdown->keys()->map(fn ($status) => str_replace('_', ' ', (string) $status))->values()->all());
        const statusValues = @json($statusBreakdown->values()->all());

        new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: trendLabels,
                datasets: [
                    {
                        label: 'Revenue (₹)',
                        data: revenueValues.map((value) => value / 100),
                        borderColor: '#174c4a',
                        backgroundColor: 'rgba(11, 31, 58, 0.08)',
                        tension: 0.35,
                        fill: true,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Consultations',
                        data: consultationValues,
                        borderColor: '#b96d46',
                        backgroundColor: 'rgba(201, 162, 39, 0.12)',
                        tension: 0.35,
                        fill: true,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    y: { beginAtZero: true, position: 'left' },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } }
                }
            }
        });

        new Chart(document.getElementById('statusChart'), {
            type: 'doughnut',
            data: {
                labels: statusLabels.length ? statusLabels : ['No data'],
                datasets: [{
                    data: statusValues.length ? statusValues : [1],
                    backgroundColor: ['#174c4a', '#b96d46', '#24645f', '#e7bca6', '#697774', '#e4ddd2'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: { legend: { position: 'bottom' } }
            }
        });
    </script>
@endsection
