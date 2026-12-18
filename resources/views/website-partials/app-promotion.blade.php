<section class="app-promotion" id="get-the-app" aria-labelledby="app-promo-title">
    <div class="shell section">
        <header class="app-promo-heading">
            <h2 id="app-promo-title">Take LawQik with you</h2>
            <p>Talk to a lawyer, share documents and keep track of your legal work from your phone.</p>
            <a class="button button-primary" href="{{ $appUrl ?? route('website.app') }}">{{ $appUrl ? 'Download the LawQik app' : 'See app download options' }} <span aria-hidden="true">↗</span></a>
        </header>
        <div class="app-promo-grid">
            <div class="app-features app-features-left">
                <article class="app-feature"><span class="service-icon app-feature-icon" data-icon="call" aria-hidden="true"></span><h3>Find an advocate</h3><p>Search by practice area and compare profiles.</p><span class="feature-arrow" aria-hidden="true">→</span></article>
                <article class="app-feature"><span class="service-icon app-feature-icon" data-icon="chat" aria-hidden="true"></span><h3>Chat, audio or video</h3><p>Choose the consultation format that suits you.</p><span class="feature-arrow" aria-hidden="true">→</span></article>
            </div>
            <div class="app-phone" role="img" aria-label="Illustrated LawQik mobile app preview showing consultation, document review, and order history">
                <div class="app-phone-screen" aria-hidden="true">
                    <div class="app-phone-camera"></div>
                    <div class="app-phone-header">
                        <img src="{{ asset('assets/lawqik-wordmark.png') }}" alt="" width="105" height="23" loading="lazy">
                        <span>●</span>
                    </div>
                    <div class="app-phone-intro"><strong>How can we help?</strong><span>Find the right legal service</span></div>
                    <div class="app-phone-tile"><span class="service-icon" data-icon="chat"></span><span><strong>Talk to a lawyer</strong><small>Chat, audio or video</small></span></div>
                    <div class="app-phone-tile"><span class="service-icon" data-icon="document"></span><span><strong>Review a document</strong><small>Share files securely</small></span></div>
                    <div class="app-phone-tile"><span class="service-icon" data-icon="help"></span><span><strong>Ask a free question</strong><small>Browse advocate answers</small></span></div>
                    <div class="app-phone-nav"><span>Home</span><span>Advice</span><span>Orders</span></div>
                </div>
            </div>
            <div class="app-features app-features-right">
                <article class="app-feature"><span class="service-icon app-feature-icon" data-icon="document" aria-hidden="true"></span><h3>Share documents</h3><p>Upload a file and get a review from a lawyer.</p><span class="feature-arrow" aria-hidden="true">←</span></article>
                <article class="app-feature"><span class="service-icon app-feature-icon" data-icon="help" aria-hidden="true"></span><h3>Track your orders</h3><p>Find discussions, files and completed reviews in one place.</p><span class="feature-arrow" aria-hidden="true">←</span></article>
            </div>
        </div>
    </div>
</section>
