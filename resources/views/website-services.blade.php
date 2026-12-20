@extends('layouts.website')

@section('title', 'Legal services | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> LAWQIK SERVICES</p>
    <h1>Legal services</h1>
    <p>Browse consultations, document services, written advice, and free legal help.</p>
    @guest('customer-web')
        <div class="actions"><a class="button button-primary" href="{{ route('website.customer.login', ['next' => 'services']) }}">Sign in to book or order</a></div>
    @endguest
</div></section>
<div class="shell page-content">
    @foreach (App\Support\WebsiteCatalog::GROUPS as $group => $services)
        <section class="service-group"><h2>{{ $group }}</h2>
            <div class="directory-grid">
                @foreach ($services as $key => [$title, $description])
                    <a class="listing-card" href="{{ route('website.service', $key) }}"><h3>{{ $title }}</h3><p>{{ $description }}</p><span class="text-link">{{ in_array($key, ['voice', 'video']) ? 'Get the app' : 'View service' }} ↗</span></a>
                @endforeach
                @if ($loop->last)
                    <a class="listing-card" href="{{ route('website.questions') }}"><h3>Public questions and answers</h3><p>Read or ask a free question in the community.</p><span class="text-link">Browse questions ↗</span></a>
                @endif
            </div>
        </section>
    @endforeach
    @if ($customServices->isNotEmpty())
        <section class="service-group"><h2>Specialist services</h2>
            <div class="directory-grid">
                @foreach ($customServices as $service)
                    <a class="listing-card" href="{{ route('website.service', $service->public_id) }}">
                        <h3>{{ $service->title }}</h3><p>{{ $service->description }}</p>
                        <span class="text-link">View service ↗</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
