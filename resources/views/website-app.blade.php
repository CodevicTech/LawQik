@extends('layouts.website')

@section('title', 'Continue in the LawQik app')

@section('content')
@php($selected = $service['service'] ?? null)
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> MOBILE APP</p>
    <h1>Continue in LawQik</h1>
    <p>Use the client app for audio and video consultations and access your LawQik account on the go.</p>
</div></section>
<div class="shell page-content">
@if ($selected === 'consultation')
    @include('website-partials.service-guide', ['guideService' => $service['mode'] ?? 'voice'])
@endif
<div class="readable">
    @switch($selected)
        @case('consultation')
            <h3>{{ ($service['mode'] ?? 'voice') === 'video' ? 'Video consultations' : 'Audio consultations' }} are available in the app</h3>
            <p>Download the LawQik client app to book and join a call.</p>
            <ol>
                <li>Sign in to the LawQik client app.</li>
                <li>Open Find a Lawyer{{ isset($service['lawyer']) ? ' and search for '.$service['lawyer'] : '' }}.</li>
                <li>Open the advocate’s profile and choose your consultation type.</li>
            </ol>
            @break
        @case('account')
            <h3>Create a customer account</h3>
            <p><a class="text-link" href="{{ route('website.customer.register') }}">Create an account on the website</a> or register in the LawQik app.</p>
            @break
        @default
            <h3>Open the LawQik client app on your phone</h3>
            <p>Use the same account to access your consultations, documents, and community questions.</p>
    @endswitch
    @if ($appUrl)
        <a class="button button-primary" href="{{ $appUrl }}">Get the LawQik app <span aria-hidden="true">↗</span></a>
    @else
        <p class="notice">An installation link is currently unavailable. If you already have the LawQik client app, open it on your phone.</p>
    @endif
</div></div>
@endsection
 
