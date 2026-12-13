@extends('layouts.admin')

@section('title', 'Reports & exports')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="page-title h3 mb-1">Reports &amp; exports</h1>
            <p class="page-subtitle mb-0">Operational and financial summary with CSV exports.</p>
        </div>
        <form class="d-flex gap-2 align-items-end" method="GET" action="{{ route('admin.reports.index') }}">
            <div>
                <label class="form-label small" for="from">From</label>
                <input class="form-control" type="date" id="from" name="from" value="{{ $from }}">
            </div>
            <div>
                <label class="form-label small" for="to">To</label>
                <input class="form-control" type="date" id="to" name="to" value="{{ $to }}">
            </div>
            <button class="btn btn-outline-navy">Apply</button>
        </form>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['label' => 'Consultations', 'value' => number_format($summary['consultations']), 'icon' => 'bi-chat-square-text'],
                ['label' => 'Completed', 'value' => number_format($summary['completed']), 'icon' => 'bi-check2-circle'],
                ['label' => 'Cancelled', 'value' => number_format($summary['cancelled']), 'icon' => 'bi-x-circle'],
                ['label' => 'New users', 'value' => number_format($summary['new_users']), 'icon' => 'bi-people'],
                ['label' => 'Captured revenue', 'value' => '₹'.number_format($summary['revenue_minor'] / 100, 2), 'icon' => 'bi-credit-card'],
                ['label' => 'Refunded', 'value' => '₹'.number_format($summary['refunded_minor'] / 100, 2), 'icon' => 'bi-arrow-return-left'],
                ['label' => 'Platform commission', 'value' => '₹'.number_format($summary['commission_minor'] / 100, 2), 'icon' => 'bi-percent'],
                ['label' => 'Withdrawals paid', 'value' => '₹'.number_format($summary['withdrawn_minor'] / 100, 2), 'icon' => 'bi-bank'],
                ['label' => 'Service orders', 'value' => number_format($summary['service_orders']), 'icon' => 'bi-inbox'],
                ['label' => 'Written advice', 'value' => number_format($summary['written_advice']), 'icon' => 'bi-pen'],
                ['label' => 'Document analysis', 'value' => number_format($summary['document_analysis']), 'icon' => 'bi-file-earmark-break'],
                ['label' => 'Drafting', 'value' => number_format($summary['drafting']), 'icon' => 'bi-file-earmark-code'],
                ['label' => 'AI questions', 'value' => number_format($summary['ai_questions']), 'icon' => 'bi-robot'],
                ['label' => 'Credits purchased', 'value' => number_format($summary['credits_purchased']), 'icon' => 'bi-coin'],
                ['label' => 'Coupon discount', 'value' => '₹'.number_format($summary['coupon_discount_minor'] / 100, 2), 'icon' => 'bi-percent'],
            ];
        @endphp

        @foreach ($cards as $card)
            <div class="col-sm-6 col-xl-3">
                <div class="admin-card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted small">{{ $card['label'] }}</div>
                            <div class="fs-4 fw-bold">{{ $card['value'] }}</div>
                        </div>
                        <span class="stat-icon"><i class="bi {{ $card['icon'] }}"></i></span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="admin-card p-4">
        <h5 class="mb-3">CSV exports</h5>
        <p class="text-muted small">Exports respect the selected date range.</p>
        <div class="d-flex flex-wrap gap-2">
            @foreach ([
                'consultations' => 'Consultations',
                'payments' => 'Payments',
                'refunds' => 'Refunds',
                'withdrawals' => 'Withdrawals',
                'users' => 'Users',
                'reviews' => 'Reviews',
                'audit' => 'Audit logs',
                'service_orders' => 'Service orders',
                'written_advice' => 'Written advice',
                'document_analysis' => 'Document analysis',
                'drafting' => 'Drafting',
                'ai_usage' => 'AI usage',
                'credit_transactions' => 'Credit transactions',
                'coupon_redemptions' => 'Coupon redemptions',
            ] as $key => $label)
                <a class="btn btn-outline-navy"
                   href="{{ route('admin.reports.export', ['dataset' => $key, 'from' => $from, 'to' => $to]) }}">
                    <i class="bi bi-download me-2"></i>{{ $label }}
                </a>
            @endforeach
        </div>
    </div>
@endsection
