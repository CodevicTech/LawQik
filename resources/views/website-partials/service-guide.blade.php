@php($guide = App\Support\WebsiteCatalog::guide($guideService))
@if ($guide)
    <section class="service-guide" aria-labelledby="service-guide-title">
        <h2 id="service-guide-title">What to expect</h2>
        <div class="service-guide-grid">
            @foreach (['When to use it', 'What to prepare', 'How it works'] as $index => $heading)
                <article class="listing-card">
                    <h3>{{ $heading }}</h3>
                    <p>{{ $guide[$index] }}</p>
                </article>
            @endforeach
        </div>
        @if (in_array($guideService, ['analysis', 'review', 'document-support', 'drafting', 'rental', 'contract', 'legal-notice', 'sale-deed', 'property-title', 'court-orders', 'rti'], true))
            <p>Compare <a class="text-link" href="{{ route('website.service', 'analysis') }}">AI document analysis</a>, <a class="text-link" href="{{ route('website.service', 'review') }}">expert review</a>, and <a class="text-link" href="{{ route('website.service', 'drafting') }}">document drafting</a>.</p>
        @elseif (in_array($guideService, ['chat', 'session', 'advice', 'voice', 'video'], true))
            <p>Browse <a class="text-link" href="{{ route('website.lawyers') }}">advocate profiles</a> or start with the <a class="text-link" href="{{ route('website.questions') }}">public questions and answers</a>.</p>
        @endif
    </section>
@endif
