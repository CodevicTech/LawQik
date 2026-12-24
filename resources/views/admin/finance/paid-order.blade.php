@extends('layouts.admin')
@section('title', 'Manage paid order')
@section('content')
@php
    $consultation = $payment->consultation;
    $order = $payment->serviceOrder;
    $writtenAdvice = $order?->writtenAdviceOrder;
    $drafting = $order?->draftingOrder;
    $analysis = $order?->documentAnalysisOrder;
    $assignedLawyer = $consultation?->lawyerProfile?->display_name
        ?? $writtenAdvice?->lawyerProfile?->display_name
        ?? $drafting?->lawyer?->name
        ?? $analysis?->lawyer?->name;
@endphp
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="page-title h3">{{ $consultation?->consultationType?->name ?? Str::headline($order?->service_type ?? 'Paid order') }}</h1>
        <p class="page-subtitle mb-0">{{ $consultation?->public_id ?? $order?->public_id }}</p>
    </div>
    <a class="btn btn-light border" href="{{ route('admin.paid-orders.index') }}">Back to paid orders</a>
</div>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="admin-card p-3">
            <dl class="row mb-2">
                <dt class="col-sm-4">Client</dt><dd class="col-sm-8">@include('admin.partials.person', ['personName' => $payment->customer?->name, 'clientId' => $payment->customer?->public_id, 'profileId' => null])</dd>
                <dt class="col-sm-4">Lawyer</dt><dd class="col-sm-8">@include('admin.partials.person', ['personName' => $assignedLawyer ?? 'Unassigned', 'profileId' => $consultation?->lawyerProfile?->id ?? $writtenAdvice?->lawyerProfile?->id ?? $drafting?->lawyer?->lawyerProfile?->id ?? $analysis?->lawyer?->lawyerProfile?->id])</dd>
                <dt class="col-sm-4">Order status</dt><dd class="col-sm-8">{{ Str::headline($consultation?->status ?? $order?->status ?? 'Unknown') }}</dd>
                <dt class="col-sm-4">Payment</dt><dd class="col-sm-8">{{ $payment->currency }} {{ number_format($payment->total_minor / 100, 2) }} · {{ Str::headline($payment->status) }}</dd>
            </dl>
            @if (data_get($consultation?->metadata, 'business_callback_pending') && $consultation?->status === 'awaiting_assignment')
                <h2 class="h5">Business callback</h2>
                <p>Call by {{ \Carbon\Carbon::parse(data_get($consultation->metadata, 'business_callback_due_at'))->timezone('Asia/Kolkata')->format('d M Y, g:i A') }} IST.</p>
                <dl>
                    @foreach ($consultation->orderAnswers() as $answer)
                        <dt>{{ $answer['label'] }}</dt><dd>{{ $answer['value'] }}</dd>
                    @endforeach
                </dl>
                <form method="POST" action="{{ route('admin.paid-orders.complete-callback', $payment) }}" class="mb-3">
                    @csrf
                    <button class="btn btn-gold">Record completed callback</button>
                </form>
            @endif
            <div class="d-flex flex-wrap gap-2">
                @if($consultation)
                    <a class="btn btn-outline-navy" href="{{ route('admin.consultations.show', $consultation) }}">Consultation details &amp; assignment</a>
                @elseif($writtenAdvice)
                    <a class="btn btn-outline-navy" href="{{ route('admin.written-advice.show', $writtenAdvice) }}">Written advice details</a>
                @elseif($drafting)
                    <a class="btn btn-outline-navy" href="{{ route('admin.drafting.show', $drafting) }}">Drafting details</a>
                @elseif($analysis)
                    <a class="btn btn-outline-navy" href="{{ route('admin.document-analysis.show', $analysis) }}">Document analysis details</a>
                @endif
                <a class="btn btn-outline-navy" href="{{ route('admin.payments.show', $payment) }}{{ in_array($payment->status, ['captured', 'partially_refunded'], true) ? '#refund' : '' }}">
                    {{ in_array($payment->status, ['captured', 'partially_refunded'], true) ? 'Issue refund' : 'View payment' }}
                </a>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        @if($consultation?->requiresAdminAssignment())
            <div class="admin-card p-3 mb-3">@include('admin.partials.assign-order',['lawyers'=>$manualLawyers])</div>
        @endif
        @if($target)
            <div class="admin-card p-3 mb-3">
                <h2 class="h6" id="assign-order">{{ $assignedLawyer ? 'Replace lawyer' : 'Assign lawyer' }}</h2>
                @if($lawyers->isEmpty())
                    <p class="text-muted mb-0">No eligible lawyers are available.</p>
                @else
                    <form method="post" action="{{ route('admin.paid-orders.assign', $payment) }}">
                        @csrf
                        <label class="form-label" for="lawyer_profile_id">Lawyer</label>
                        <select class="form-select mb-3" id="lawyer_profile_id" name="lawyer_profile_id" required>
                            <option value="">Select a lawyer</option>
                            @foreach($lawyers as $lawyer)
                                <option value="{{ $lawyer->id }}">{{ $lawyer->display_name }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-gold">Save assignment</button>
                    </form>
                @endif
            </div>
        @endif
        @if($canClose)
            @if($order && ($writtenAdvice || $drafting || $analysis))
                @include('admin.finance.cancel-service-order')
            @endif
            <form class="admin-card p-3" method="post" action="{{ route('admin.paid-orders.close', $payment) }}">
                @csrf
                <h2 class="h6">Close order</h2>
                <p class="text-muted small">An active consultation will be completed. Unfulfilled orders may be cancelled and refunded under their cancellation policy.</p>
                <label class="form-label" for="reason">Reason</label>
                <textarea class="form-control mb-3" name="reason" id="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea>
                <button class="btn btn-outline-danger" data-confirm="Close this order?">Close order</button>
            </form>
        @endif
    </div>
</div>
@endsection
