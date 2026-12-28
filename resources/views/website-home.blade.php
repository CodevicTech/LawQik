@extends('layouts.website')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/lawqik-home.css') }}?v=mobile-hero2">
@endpush

@section('content')
<div class="home-page">
    <section class="home-hero" aria-labelledby="home-title">
        <div class="shell home-hero-grid">
            <div class="home-hero-copy">
                <h1 id="home-title">Legal help.<br> <em>Human answers.</em></h1>
                <p class="home-intro">Find an advocate for a private consultation, get a document reviewed, or ask a free legal question.</p>
                <form action="{{ route('website.lawyers') }}" method="get" class="home-search">
                    <label for="home-search">Search the advocate directory</label>
                    <div class="search-form">
                        <div class="search-input">
                            <span class="search-icon" aria-hidden="true"></span>
                            <input id="home-search" name="q" type="search" maxlength="120" placeholder="Name, city, or practice area">
                        </div>
                        <button type="submit" class="button button-primary">Find a lawyer <span aria-hidden="true">→</span></button>
                    </div>
                </form>
                <div class="home-hero-links">
                    <a class="home-feature-link" href="{{ route('website.service', 'chat') }}">Private consultations</a>
                    <a class="home-feature-link" href="{{ route('website.ask') }}">Free public questions</a>
                    <a class="home-feature-link" href="#review">Document review</a>
                    <a class="text-link" href="{{ route('website.search') }}">Search all of LawQik <span aria-hidden="true">↗</span></a>
                    <a class="text-link" href="#get-the-app">App features &amp; download <span aria-hidden="true">↓</span></a>
                </div>
            </div>

            <div class="home-portrait{{ $hero ? ' home-portrait-custom' : '' }}">
                @if ($hero && $hero->image_url !== '/assets/img/advocate-video-consult.jpg')
                    <img src="{{ $hero->image_url }}" alt="{{ $hero->title }}" fetchpriority="high">
                @else
                    <img src="{{ asset('assets/lawqik-video-consultation.jpg') }}?v=consultation2" alt="An advocate discusses a document with a client" width="1536" height="1024" fetchpriority="high">
                @endif
            </div>
        </div>
    </section>

    <section class="shell home-options" aria-labelledby="home-options-title">
        <h2 id="home-options-title">Start with what you need</h2>
        <div class="home-options-grid">
            @foreach ([
                ['chat', 'Chat with a lawyer', 'Book a private text consultation on the website.', route('website.service', 'chat')],
                ['document', 'Check a document', 'Compare AI analysis with an advocate’s review.', '#review'],
                ['call', 'Get business help', 'Browse registrations, filings, and related services.', $featuredServices->isNotEmpty() ? '#business-services' : route('website.services')],
                ['help', 'Ask a free question', 'Post a public question for an advocate to answer.', route('website.ask')],
            ] as [$icon, $title, $copy, $url])
                <a class="home-option" href="{{ $url }}">
                    <span class="service-icon" data-icon="{{ $icon }}" aria-hidden="true"></span>
                    <h3>{{ $title }}</h3>
                    <p>{{ $copy }}</p>
                    <span class="home-arrow" aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    </section>

    <nav class="home-practices" aria-labelledby="practice-title">
        <div class="shell home-practice-inner">
            <h2 id="practice-title">Browse by practice area</h2>
            <ul>
                @foreach (['Family' => 'Family', 'Property' => 'Property', 'Criminal' => 'Criminal', 'Business' => 'Business', 'Consumer' => 'Consumer', 'Employment' => 'Employment', 'Civil' => 'Civil', 'Intellectual property' => 'Intellectual Property'] as $label => $query)
                    <li><a href="{{ route('website.lawyers', ['q' => $query]) }}">{{ $label }} <span aria-hidden="true">↗</span></a></li>
                @endforeach
            </ul>
        </div>
    </nav>

    <section class="shell home-section advocate-section" aria-labelledby="home-advocates-title" data-live-advocates="{{ route('website.home.advocates', absolute: false) }}">
        @include('website-partials.advocate-carousel')
    </section>

    @if ($banners->isNotEmpty())
        <section class="shell banner-grid" aria-label="LawQik announcements">
            @foreach ($banners as $banner)
                @php($link = App\Http\Controllers\WebsiteController::publicAssetUrl($banner->link_url))
                <article class="site-banner">
                    <img src="{{ $banner->image_url }}" alt="" loading="lazy" width="640" height="300">
                    <div><h3>{{ $banner->title }}</h3>@if ($banner->subtitle)<p>{{ $banner->subtitle }}</p>@endif
                        @if ($link)<a class="text-link" href="{{ $link }}">View details ↗</a>@endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    <section class="home-services" id="services" aria-labelledby="services-title">
        <div class="shell home-section">
            <div class="section-heading">
                <div><h2 id="services-title">Legal services</h2><p>Book a consultation or get help with a specific task.</p></div>
                <a class="button button-light" href="{{ route('website.services') }}">Browse all services <span aria-hidden="true">↗</span></a>
            </div>
            <div class="home-service-grid">
                @foreach ([
                    ['chat', 'Book a consultation', 'Choose a fixed chat session and an available time.', 'session'],
                    ['document', 'Draft a document', 'Get help preparing an agreement, legal notice, or other document.', 'drafting'],
                    ['help', 'Get written advice', 'Submit your question and receive a written response from an advocate.', 'advice'],
                ] as [$icon, $title, $description, $service])
                    <a class="home-service" href="{{ route('website.service', $service) }}">
                        <span class="service-icon" data-icon="{{ $icon }}" aria-hidden="true"></span>
                        <span><strong>{{ $title }}</strong><span>{{ $description }}</span></span>
                        <span class="home-arrow" aria-hidden="true">↗</span>
                    </a>
                @endforeach
            </div>
            @if ($featuredServices->isNotEmpty())
                <section class="home-business" id="business-services" aria-labelledby="home-business-title">
                    <div class="section-heading">
                        <div><h2 id="home-business-title">Business services</h2><p>See each service for what’s included and any separate fees.</p></div>
                    </div>
                    <div class="home-business-grid">
                        @foreach ($featuredServices as $service)
                            <a class="home-business-card" href="{{ route('website.service', $service->public_id) }}">
                                <h3>{{ $service->title }}</h3>
                                <span class="home-business-price">₹{{ number_format($service->total_minor / 100, $service->total_minor % 100 ? 2 : 0) }}</span>
                                <span class="home-arrow" aria-hidden="true">↗</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
            <div class="home-review" id="review" aria-labelledby="review-title">
                <div>
                    <p class="home-kicker">Document review</p>
                    <h2 id="review-title">Know what you’re signing.</h2>
                    <p>Review an agreement, deed, or contract before you commit.</p>
                    @if ($documentPrices !== [])
                        <dl class="home-review-rates" aria-label="Advocate review prices by document length">
                            @foreach (['Under 10 pages', '10–20 pages', 'Over 20 pages'] as $index => $band)
                                <div><dt>{{ $band }}</dt><dd>₹{{ number_format($documentPrices[$index]['price_minor'] / 100, $documentPrices[$index]['price_minor'] % 100 ? 2 : 0) }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
                <div class="home-review-links">
                    <a href="{{ route('website.service', 'review') }}"><span><strong>Lawyer document review</strong><small>Send your document to an advocate for review.</small></span><span class="home-arrow" aria-hidden="true">↗</span></a>
                    <a href="{{ route('website.service', 'analysis') }}"><span><strong>AI document analysis</strong><small>Get a first pass before speaking with a lawyer.</small></span><span class="home-arrow" aria-hidden="true">↗</span></a>
                </div>
            </div>
        </div>
    </section>

    <section class="shell home-section home-order-guide" aria-labelledby="home-order-guide-title">
        <div>
            <h2 id="home-order-guide-title">Know what happens next</h2>
            <a class="text-link" href="{{ route('website.service', 'orders') }}">Open My orders <span aria-hidden="true">↗</span></a>
        </div>
        <ol>
            <li><h3>Send your request</h3><p>Choose a service, share your details, and upload any documents the form asks for.</p></li>
            <li><h3>Review the total</h3><p>See the amount due before you confirm payment.</p></li>
            <li><h3>Follow your order</h3><p>Use the same account on the website or app to see status updates, messages, and available files.</p></li>
        </ol>
    </section>

    <section class="shell home-section" aria-labelledby="home-questions-title">
        <div class="section-heading">
            <div><h2 id="home-questions-title">Free questions and answers</h2><p>Read recent public answers from verified advocates.</p></div>
            <div class="actions">
                <a class="button button-light" href="{{ route('website.questions') }}">Browse questions</a>
                <a class="button button-primary" href="{{ route('website.ask') }}">Ask a free question</a>
            </div>
        </div>
        @if ($answered->isEmpty())
            <p class="home-empty">Recent advocate answers will appear here. You can still post a question.</p>
        @else
            <div class="home-answer-grid">
                @foreach ($answered as $question)
                    <article class="listing-card home-answer">
                        @if ($question->category)<span class="tag">{{ $question->category }}</span>@endif
                        <h3>{{ $question->title }}</h3>
                        <p>{{ Illuminate\Support\Str::limit(Illuminate\Support\Str::squish($question->answer), 180) }}</p>
                        <p class="answer-byline">{{ $question->advocate }}
                            @if ($question->answered_at)
                                @php($answerDate = Illuminate\Support\Carbon::parse($question->answered_at)->timezone('Asia/Kolkata'))
                                · <time datetime="{{ $answerDate->toIso8601String() }}">{{ $answerDate->format('j M Y') }}</time>
                            @endif
                        </p>
                        <a class="text-link" href="{{ route('website.question', $question->id) }}" aria-label="Read answer to {{ $question->title }}">Read full answer ↗</a>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @include('website-partials.app-promotion')

    <section class="shell home-section faq" aria-labelledby="faq-title">
        <div><h2 id="faq-title">Common questions</h2></div>
        <div>
            <details><summary>How do I find a lawyer for my issue?</summary><p>Search by practice area, city, or lawyer name in the directory. Open a profile to see the advocate’s experience and consultation options.</p></details>
            <details><summary>How can I consult a lawyer online?</summary><p>Book text consultations here. Download the LawQik app for audio or video calls.</p></details>
            <details><summary>Can I get a document reviewed?</summary><p>Open Legal services and choose AI document analysis or Expert document review.</p></details>
            <details><summary>Where do I see prices?</summary><p>LawQik shows the price before you confirm a paid consultation or service.</p></details>
        </div>
    </section>
</div>
@endsection
