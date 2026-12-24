@extends('layouts.admin')
@php
    $titles=['search'=>'Global search','finance'=>'Financial overview','growth'=>'Business analytics','risk'=>'Risk review','overdue'=>'Overdue work','communications'=>'Communication centre','website'=>'Website content'];
    $notes=[
        'finance'=>'INR by transaction date. Net commission includes ledger reversals. Estimated operating profit subtracts recorded operating expenses from net commission. Exclude gateway charges already deducted in the ledger.',
        'growth'=>'Conversion counts new customers who made a captured payment in this period. Service popularity includes unpaid bookings.',
        'risk'=>'Manual review only. Flags include 5 failed payments, 3 refunded payments, 6 bookings in one hour or 2 distinct unresolved reported posts. No accounts are automatically banned.',
        'overdue'=>'Includes failed assignments, disputes, overdue callbacks, assignment waits over five minutes, accepted sessions delayed ten minutes and missed service deadlines. Paid services without a deadline are checked after 24 hours.',
        'search'=>'Search customers, advocates, consultations, service orders, payments and support tickets. Up to 25 matches per group.',
        'communications'=>'Review delivery history, send a notification or prepare a WhatsApp message.',
        'website'=>'Manage website navigation, homepage sections and public announcements.',
    ];
@endphp
@section('title',$titles[$panel])
@section('content')
<a href="{{ route('admin.dashboard') }}" class="small">← Action dashboard</a>
<h1 class="page-title h3 mt-2">{{ $titles[$panel] }}</h1>
<p class="page-subtitle">{{ $notes[$panel] }}</p>
@if(in_array($panel,['finance','risk','growth']))
    <div class="d-flex gap-2 mb-3 flex-wrap">
        @foreach([7,30,90,365] as $period)
            <a href="?days={{ $period }}" class="btn btn-sm {{ $days === $period ? 'btn-gold':'btn-outline-navy' }}">{{ $period }} days</a>
        @endforeach
        <a href="{{ url('/admin/reports') }}" class="btn btn-sm btn-light border">Reports & exports</a>
    </div>
@endif
@if($panel==='search')
    <form method="get" class="input-group mb-4">
        <input class="form-control" type="search" placeholder="Name, phone, email, bar number or reference" name="term" value="{{ request('term') }}" required minlength="2" maxlength="100" aria-label="Global search" autofocus>
        <button class="btn btn-gold">Search</button>
    </form>
@endif
<div class="row g-3 mb-3">
    @foreach($cards as $caption=>$amount)
        <div class="col-sm-6 col-xl-4"><div class="admin-card p-3 h-100">
            <div class="small text-muted">{{ $caption }}</div><strong class="fs-4">{{ $amount }}</strong>
        </div></div>
    @endforeach
</div>
@if($panel==='finance')
    <details class="admin-card p-3 mb-3">
        <summary>Operating expenses · record or correct an entry</summary>
        <form method="post" action="{{ route('admin.operations.expense') }}" class="row g-2 my-3">
            @csrf
            <input type="hidden" name="reference" value="{{ Str::uuid() }}">
            <label class="col-md-3">Date (IST)<input class="form-control" type="date" name="spent_on" value="{{ now('Asia/Kolkata')->toDateString() }}" required></label>
            <label class="col-md-4">Description<input class="form-control" name="description" maxlength="150" required></label>
            <label class="col-md-3">Amount (₹)<input class="form-control" type="number" min="0.01" step="0.01" name="amount" required></label>
            <div class="col-md-2 align-self-end"><button class="btn btn-gold">Record cost</button></div>
        </form>
        @foreach($expenses as $expense)
            <form class="d-flex gap-2 align-items-center py-2 border-top" method="post" action="{{ route('admin.operations.expense') }}" onsubmit="return confirm('Void this expense? It will remain in the audit log.')">
                @csrf
                <input type="hidden" name="reference" value="{{ $expense->reference }}">
                <span>{{ $expense->spent_on }} · {{ $expense->description }}</span>
                <strong class="ms-auto">₹{{ number_format($expense->amount_minor/100,2) }}</strong>
                <button name="void" value="1" class="btn btn-sm btn-outline-danger">Void</button>
            </form>
        @endforeach
        @include('admin.partials.pagination',['paginator'=>$expenses])
    </details>
@endif
@if($panel==='website')
    <div class="d-flex gap-2 mb-3 flex-wrap">
        @foreach(['banners?placement=website_hero'=>'Main image','banners?placement=website_banner'=>'Promotions','banners?placement=home'=>'App slider','faqs'=>'FAQs','pages'=>'Pages'] as $key=>$title)
            <a href="{{ url('/admin/'.$key) }}" class="btn btn-outline-navy">{{ $title }}</a>
        @endforeach
    </div>
    <form class="admin-card p-4" method="post" action="{{ route('admin.operations.save') }}">
        @csrf
        <h2 class="h5">Menu labels</h2><p class="small text-muted">Keep labels short for smaller screens.</p>
        <div class="row g-3 mb-4">
        @foreach(\App\Http\Controllers\Admin\OperationsController::MENU as $key=>$default)
            <label class="col-md-6">{{ $default }}<input class="form-control" name="menu[{{ $key }}]" required maxlength="32" value="{{ old('menu.'.$key,$content['menu'][$key] ?? $default) }}"></label>
        @endforeach
        </div>
        <h2 class="h5">Homepage sections</h2>
        @foreach(\App\Http\Controllers\Admin\OperationsController::SECTIONS as $key=>$default)
            <div class="d-flex gap-3 align-items-end mb-2">
                <label class="flex-grow-1">{{ $default }}<input class="form-control" name="sections[{{ $key }}]" required maxlength="90" value="{{ old('sections.'.$key,$content['sections'][$key] ?? $default) }}"></label>
                <label class="pb-2"><input type="checkbox" name="hidden[{{ $key }}]" value="1" @checked(old('hidden.'.$key,$content['hidden'][$key] ?? false))> Hide</label>
            </div>
        @endforeach
        <label class="w-100 mt-3">Public announcement<input class="form-control" name="notice" maxlength="160" value="{{ old('notice',$content['notice'] ?? '') }}"></label>
        <label class="w-100 mt-3">Customer testimonial with permission<textarea class="form-control" name="quote" maxlength="350">{{ old('quote',$content['quote'] ?? '') }}</textarea></label>
        <label class="w-100 my-3">Approved attribution<input class="form-control" name="attribution" maxlength="75" value="{{ old('attribution',$content['attribution'] ?? '') }}"></label>
        <button class="btn btn-gold">Publish changes</button> <a class="btn btn-light" target="_blank" href="/">View website</a>
    </form>
@elseif($panel==='communications')
    <div class="admin-card p-4">
        <h2 class="h5">App announcements and delivery</h2>
        <div class="d-flex flex-wrap gap-2 mb-4">
            @foreach(['notifications'=>'Send or view history','notifications?status=failed'=>'Failed notifications','api-settings'=>'Provider settings','api-settings#smtp'=>'Email setup','operations/website'=>'Website announcement','apps/client/customisation'=>'Support contacts'] as $path=>$name)
                <a href="{{ url('/admin/'.$path) }}" class="btn btn-outline-navy">{{ $name }}</a>
            @endforeach
        </div>
        <h2 class="h5">WhatsApp</h2>
        <p>Prepare a message for a consenting recipient. Review and send in WhatsApp. Avoid private case details.</p>
        <form id="compose">
            <label class="w-100">Number with country code<input name="recipient" class="form-control" required pattern="\+?[1-9][0-9]{7,14}" placeholder="+91…"></label>
            <label class="w-100 my-3">Message<textarea class="form-control" name="message" required maxlength="800"></textarea></label>
            <button class="btn btn-gold">Open WhatsApp draft</button>
        </form>
        <script data-admin-page>document.getElementById('compose').onsubmit = function(e){e.preventDefault();window.open('https://wa.me/'+this.recipient.value.replace(/\D/g,'')+'?text='+encodeURIComponent(this.message.value),'_blank','noopener,noreferrer');};</script>
    </div>
@else
    <div class="admin-card">
        @forelse($rows as [$type,$title,$detail,$link])
            <a class="d-flex flex-wrap align-items-center gap-2 border-bottom text-decoration-none p-3" href="{{ $link }}">
                <span class="badge bg-light text-dark">{{ str($type)->replace('_',' ')->title() }}</span>
                <strong class="text-break">{{ $title }}</strong>
                <span class="ms-auto small text-muted text-break">{{ $detail }} →</span>
            </a>
        @empty
            <div class="admin-empty">{{ $panel==='search' ? (request('term') ? 'No matches found.' : 'Enter at least two characters.') : 'No records for this view.' }}</div>
        @endforelse
        @if($pages) @include('admin.partials.pagination',['paginator'=>$pages]) @endif
    </div>
@endif
@endsection
