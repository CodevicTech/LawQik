@extends('layouts.website')

@section('content')
<section class="shell hero">
    <div class="hero-copy">
        <p class="eyebrow"><span></span> LEGAL HELP FOR REAL LIFE</p>
        <h1>Legal help.<br><em>Human answers.</em></h1>
        <p class="hero-description">Talk to an advocate, get a document reviewed, or find the right legal service. Take the next step with LawQik.</p>
        <div class="actions">
            <a class="button button-primary" href="{{ route('website.lawyers') }}">Find a lawyer <span aria-hidden="true">↗</span></a>
            <a class="button button-light" href="{{ route('website.ask') }}">Ask a free question</a>
        </div>
        <div class="hero-notes"><span><b aria-hidden="true">✓</b> Verified advocate profiles</span><span><b aria-hidden="true">✓</b> Private online chat</span></div>
    </div>
    <div class="hero-art">
        <img src="{{ $hero?->image_url ?? asset('assets/lawqik-hero.jpg') }}" alt="{{ $hero?->title ?? '' }}" fetchpriority="high" width="1122" height="1402">
        <a class="hero-art-note" href="{{ route('website.service', 'chat') }}">
            <span class="service-icon" data-icon="chat" aria-hidden="true"></span>
            <span><strong>Chat with a lawyer</strong><small>Browse advocates who offer chat</small></span>
            <span aria-hidden="true">↗</span>
        </a>
    </div>
</section>

<section class="shell finder-overlap" aria-labelledby="finder-title">
    <div class="finder">
        <div><p class="eyebrow"><span></span> FIND LEGAL HELP</p><h2 id="finder-title">What do you need help with?</h2></div>
        <div class="finder-controls">
            <form action="{{ route('website.lawyers') }}" method="get" class="search-form">
                <label class="sr-only" for="home-search">Search by lawyer name, city or practice area</label>
                <div class="search-input"><span class="search-icon" aria-hidden="true"></span><input id="home-search" name="q" type="search" maxlength="120" placeholder="Lawyer, city, or practice area"></div>
                <button class="button button-primary">Search <span aria-hidden="true">→</span></button>
            </form>
            <div class="chips"><span>Popular</span>
                @foreach (['Family', 'Property', 'Consumer', 'Business'] as $topic)
                    <a href="{{ route('website.lawyers', ['q' => $topic]) }}">{{ $topic }}</a>
                @endforeach
            </div>
        </div>
    </div>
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

<section class="shell section advocate-section" aria-labelledby="home-advocates-title" data-live-advocates="{{ route('website.home.advocates', absolute: false) }}">
    @include('website-partials.advocate-carousel')
</section>

<section class="shell section" id="services" aria-labelledby="services-title">
    <div class="section-heading">
        <div><p class="eyebrow"><span></span> SERVICES</p><h2 id="services-title">How can we help?</h2></div>
        <a class="button button-light" href="{{ route('website.services') }}">Browse all services ↗</a>
    </div>
    <div class="service-grid">
        @foreach ([
            ['call', 'Find a lawyer', 'Search approved advocates by name, city or practice area.', route('website.lawyers'), 'Browse the directory'],
            ['chat', 'Chat with a lawyer', 'Put your questions in writing and get one-to-one guidance.', route('website.service', 'chat'), 'Start a chat'],
            ['document', 'Review a document', 'Compare an AI document check and an expert review.', '#review', 'Compare reviews'],
            ['help', 'Public questions and answers', 'Read public answers or ask advocates a free question.', route('website.questions'), 'Browse questions'],
        ] as [$icon, $title, $description, $url, $label])
            <a class="service-card" href="{{ $url }}">
                <span class="service-icon" aria-hidden="true" data-icon="{{ $icon }}"></span>
                <h3>{{ $title }}</h3><p>{{ $description }}</p>
                <span class="text-link">{{ $label }} <span aria-hidden="true">↗</span></span>
            </a>
        @endforeach
    </div>
    <div class="catalog">
        <div><h3>Get legal work done</h3><p>Order services or book a text consultation online.</p></div>
        <div class="catalog-links">
            @foreach ([
                ['drafting', 'Document drafting', 'Get help preparing an agreement, notice, or other document.'],
                ['advice', 'Written legal advice', 'Request a written response to your legal question.'],
                ['session', 'Fixed-session consultations', 'Choose a consultation package and an available time.'],
            ] as [$service, $title, $copy])
                <a href="{{ route('website.service', $service) }}"><span><strong>{{ $title }}</strong><small>{{ $copy }}</small></span><span aria-hidden="true">↗</span></a>
            @endforeach
        </div>
    </div>
</section>

<section class="categories-section" aria-labelledby="categories-title">
    <div class="shell section">
        <div class="section-heading"><div><p class="eyebrow"><span></span> LAWYER DIRECTORY</p><h2 id="categories-title">Browse by practice area</h2></div><a class="button button-light" href="{{ route('website.lawyers') }}">Browse all lawyers <span aria-hidden="true">↗</span></a></div>
        <div class="category-grid">
            @foreach (['Family & marriage' => 'Family', 'Property & real estate' => 'Property', 'Criminal matters' => 'Criminal', 'Business & contracts' => 'Business', 'Consumer disputes' => 'Consumer', 'Employment matters' => 'Employment', 'Civil disputes' => 'Civil', 'Intellectual property' => 'Intellectual Property'] as $label => $query)
                <a href="{{ route('website.lawyers', ['q' => $query]) }}">{{ $label }} <span aria-hidden="true">↗</span></a>
            @endforeach
        </div>
    </div>
</section>

<section class="shell section" id="review" aria-labelledby="review-title">
    <div class="section-heading"><div><p class="eyebrow"><span></span> DOCUMENT REVIEW</p><h2 id="review-title">Know what you’re signing.</h2></div><p>Choose a review for an agreement, deed, or contract.</p></div>
    <div class="review-grid">
        <article class="review-card"><span class="service-icon" data-icon="document" aria-hidden="true"></span><h3>AI document analysis</h3><p>Get a first pass through the document before deciding what to discuss with a lawyer.</p><a class="text-link" href="{{ route('website.service', 'analysis') }}">Explore AI analysis <span aria-hidden="true">↗</span></a></article>
        <article class="review-card"><span class="service-icon" data-icon="help" aria-hidden="true"></span><h3>Lawyer document review</h3><p>Get an advocate’s review of your uploaded document.</p><a class="text-link" href="{{ route('website.service', 'review') }}">Get expert review <span aria-hidden="true">↗</span></a></article>
    </div>
</section>

<section class="steps-section" aria-labelledby="steps-title">
    <div class="shell section"><p class="eyebrow"><span></span> HOW TO GET STARTED</p><h2 id="steps-title">From question to next step.</h2>
        <ol class="steps">
            <li><span>1</span><h3>Choose your legal topic</h3><p>Search the directory or pick a service.</p></li>
            <li><span>2</span><h3>Find an advocate or service</h3><p>Compare expertise and consultation options.</p></li>
            <li><span>3</span><h3>Continue in LawQik</h3><p>Book text consultations, upload documents and track orders online.</p></li>
        </ol>
    </div>
</section>

<section class="shell section" aria-labelledby="home-questions-title">
    <div class="section-heading">
        <div><h2 id="home-questions-title">Free questions and answers</h2><p>Read recent public answers from verified advocates.</p></div>
        <div class="actions">
            <a class="button button-light" href="{{ route('website.questions') }}">Browse questions</a>
            <a class="button button-primary" href="{{ route('website.ask') }}">Ask a free question</a>
        </div>
    </div>
    @if ($answered->isEmpty())
        <p class="notice">Recent advocate answers will appear here. You can still post a question.</p>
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

<section class="shell section faq" aria-labelledby="faq-title">
    <div><p class="eyebrow"><span></span> FAQs</p><h2 id="faq-title">Common questions</h2></div>
    <div>
        <details><summary>How do I find a lawyer for my issue?</summary><p>Search by practice area, city, or lawyer name in the directory. Open a profile to see the advocate’s experience and consultation options.</p></details>
        <details><summary>How can I consult a lawyer online?</summary><p>Book text consultations here. Download the LawQik app for audio or video calls.</p></details>
        <details><summary>Can I get a document reviewed?</summary><p>Open Legal services and choose AI document analysis or Expert document review.</p></details>
        <details><summary>Where do I see prices?</summary><p>LawQik shows the price before you confirm a paid consultation or service.</p></details>
    </div>
</section>
@endsection
