<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('description', 'Find an advocate, explore legal services and get help with your legal documents on LawQik.')">
    <title>@yield('title', 'LawQik | Legal help for real life')</title>
    <link rel="stylesheet" href="{{ asset('assets/lawqik.css') }}?v=footer1">
    @stack('styles')
    <link rel="icon" href="{{ asset('assets/lawqik-app-mark.png') }}">
    <script src="{{ asset('assets/lawqik.js') }}" defer></script>
</head>
<body>
@php($home = route('website.home'))
<a class="skip-link" href="#main">Skip to content</a>
<div class="topline">
    <div class="shell topline-inner">
        <span class="topline-trust">LEGAL SUPPORT ACROSS INDIA</span>
        <div class="topline-links">
            <a href="{{ route('website.lawyer.register') }}">Register as a lawyer</a>
            <a href="mailto:support@lawqik.com">Support: support@Lawqik.com</a>
            <a class="topline-app" href="{{ route('website.app') }}">LawQik app <span aria-hidden="true">↗</span></a>
        </div>
    </div>
</div>
<header class="site-header">
    <div class="shell nav">
        <a class="brand" href="{{ $home }}" aria-label="LawQik home">
            <img src="{{ asset('assets/lawqik-wordmark.png') }}" alt="LawQik" width="152" height="33">
        </a>
        <button type="button" class="menu-toggle" aria-expanded="false" aria-controls="main-navigation" data-menu>Menu</button>
        <nav id="main-navigation" class="nav-links" aria-label="Main navigation">
            <a href="{{ route('website.lawyer.register') }}">Register as a lawyer</a>
            <details class="nav-drop"><summary>Find a lawyer</summary><div class="nav-panel">
                <a href="{{ route('website.lawyers') }}">Search lawyers by name, city or practice area</a>
                <a href="{{ route('website.service', 'chat') }}">Chat with a lawyer</a>
                <a href="{{ route('website.service', 'session') }}">Schedule a chat</a>
                <a href="{{ route('website.service', 'voice') }}">Audio call · Get the app</a>
                <a href="{{ route('website.service', 'video') }}">Video call · Get the app</a>
                <a href="{{ route('website.questions') }}">Read public answers</a>
            </div></details>
            <details class="nav-drop nav-drop-wide"><summary>Legal services</summary><div class="nav-panel nav-panel-grid">
                @foreach (App\Support\WebsiteCatalog::GROUPS as $group => $services)
                    <div><strong>{{ $group }}</strong>
                        @foreach ($services as $key => [$label])
                            <a href="{{ route('website.service', $key) }}">{{ $label }}@if (in_array($key, ['voice', 'video'], true)) <small class="nav-app-only">App only</small>@endif</a>
                        @endforeach
                    </div>
                @endforeach
                <a class="text-link nav-all" href="{{ route('website.services') }}">Browse all services ↗</a>
            </div></details>
            <details class="nav-drop"><summary>Document review</summary><div class="nav-panel">
                <a href="{{ route('website.service', 'analysis') }}">AI document analysis</a>
                <a href="{{ route('website.service', 'review') }}">Expert document review</a>
                <a href="{{ route('website.service', 'drafting') }}">Draft a document</a>
            </div></details>
            <details class="nav-drop"><summary>Free Q&amp;A</summary><div class="nav-panel">
                <a href="{{ route('website.ask') }}">Ask a free question</a>
                <a href="{{ route('website.questions') }}">Read advocate answers</a>
            </div></details>
            <details class="nav-drop"><summary>Legal resources</summary><div class="nav-panel nav-panel-right">
                <a href="{{ route('website.resources') }}">All resources</a>
                <a href="{{ route('website.resources', ['section' => 'news']) }}">Legal news and updates</a>
                <a href="{{ route('website.resources', ['section' => 'codes']) }}">BNS / BNSS / BSA</a>
                <a href="{{ route('website.resources', ['section' => 'judgments']) }}">Landmark judgments</a>
                <a href="{{ route('website.resources', ['section' => 'learning']) }}">Legal guides</a>
            </div></details>
            @auth('customer-web')
                <a href="{{ route('website.account') }}">My account</a>
                <a class="button nav-action" href="{{ route('website.service', 'orders') }}">My orders</a>
            @else
                <a class="button nav-action" href="{{ route('website.customer.login', ['next' => 'services']) }}">Sign in</a>
            @endauth
        </nav>
    </div>
</header>
<main id="main">@yield('content')</main>
<footer class="site-footer">
    <div class="shell footer-main">
        <div><a class="brand footer-brand" href="{{ $home }}"><img src="{{ asset('assets/lawqik-wordmark.png') }}" alt="LawQik" width="152" height="33"></a><p>Find the right legal help for your next step.</p></div>
        <div><strong>Get help</strong><a href="{{ route('website.lawyers') }}">Find a lawyer</a><a href="{{ route('website.ask') }}">Ask a question</a><a href="{{ $home }}#review">Document review</a></div>
        <div><strong>Explore</strong><a href="{{ route('website.services') }}">Legal services</a><a href="{{ route('website.questions') }}">Public Q&amp;A</a><a href="{{ route('website.resources') }}">Legal resources</a><a href="{{ route('website.app') }}">LawQik app</a></div>
    </div>
    <div class="shell footer-end"><span>© {{ now()->year }} LawQik</span><a href="{{ route('admin.login') }}">Staff access</a></div>
    <nav class="shell footer-social" aria-label="Social media" data-footer-social-standalone></nav>
    <p class="shell footer-partner">Technology partner <a href="https://codevictech.in">Codevic Technologies</a></p>
</footer>
<script type="module" src="{{ asset('assets/footer-social.js') }}"></script>
@stack('scripts')
</body>
</html>
