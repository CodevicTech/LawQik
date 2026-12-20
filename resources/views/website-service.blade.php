@extends('layouts.website')

@section('title', $description[0].' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> LAWQIK SERVICES</p>
    <h1>{{ $description[0] }}</h1><p>{{ $description[1] }}</p>
    @if ($custom)<p class="service-price"><strong>₹{{ number_format($custom['total_minor'] / 100, $custom['total_minor'] % 100 ? 2 : 0) }}</strong> service fee</p>@endif
    @if ($lawyer)<p>Selected advocate · {{ $lawyer->display_name }}</p>@endif
</div></section>
<div class="shell page-content">
    @include('website-partials.service-guide', ['guideService' => $service])
    @guest('customer-web')
        <div class="readable">
            <p>Sign in to {{ in_array($flow, ['chat', 'session']) ? 'start or book a consultation' : 'continue with this service' }}.</p>
            <a class="button button-primary" href="{{ route('website.customer.login', ['next' => $service, 'lawyer' => $lawyer?->id]) }}">Sign in to continue</a>
            <a class="button button-light" href="{{ route('website.services') }}">All services</a>
        </div>
    @else
        <div class="service-workspace" data-workspace data-flow="{{ $flow }}" data-service="{{ $service }}" data-title="{{ $description[0] }}"
            data-base="{{ url('/customer/data') }}" data-lawyer="{{ $lawyer?->id }}" data-profile-template="{{ route('website.lawyer', 0) }}"
            data-orders="{{ route('website.service', 'orders') }}" data-customer="{{ auth('customer-web')->id() }}" data-app-url="{{ route('website.app') }}"
            data-stripe-key="{{ config('payment.gateways.stripe.publishable_key') }}">
            <p data-error class="notice notice-error" role="alert" hidden></p>
            <p data-status class="notice" role="status" hidden></p>
            @if ($flow === 'session' && ! $lawyer)
                <section><h2>Choose an advocate</h2><p>Open an advocate’s profile and select Schedule a chat.</p>
                    <a class="button button-primary" href="{{ route('website.lawyers', ['mode' => 'chat']) }}">Find a chat lawyer</a>
                </section>
            @elseif ($flow === 'review' && $documentTypes === [])
                <p class="notice">Document review is currently unavailable.</p>
            @elseif (in_array($flow, ['chat', 'session', 'advice', 'analysis', 'review', 'custom', 'drafting', 'ai', 'credits']))
                <section data-request-panel>
                    <h2>{{ match ($flow) { 'chat' => 'Consultation details', 'session' => 'Choose an appointment', 'ai' => 'Ask the AI Legal Assistant', 'credits' => 'Choose a credit package', default => 'Request details' } }}</h2>
                    @if (in_array($flow, ['ai','credits']))<p data-balance role="status">Checking available questions and credits…</p>@endif
                    @if ($flow === 'ai')<div class="thread" data-ai-thread aria-live="polite"></div>@endif
                    <form data-request>
                        @if (in_array($flow, ['chat', 'session', 'advice']))
                            <label class="field">Practice area
                                <select name="subcategory_id" required><option value="">Choose a practice area</option>
                                    @foreach ($topics as $topic)<option value="{{ $topic->id }}">{{ $topic->name }}</option>@endforeach
                                </select>
                            </label>
                        @endif
                        @if (in_array($flow, ['chat', 'session']))
                            <label class="field">Duration<select name="duration_minutes"><option value="15">15 minutes</option><option value="30">30 minutes</option><option value="45">45 minutes</option></select></label>
                            @if ($flow === 'session')
                                <label class="field">Date in India<input name="date" type="date" required></label>
                                <label class="field">Available start time<select name="scheduled_at" required><option value="">Choose a date first</option></select></label>
                            @endif
                            <label class="field">What would you like to discuss?<textarea name="notes" maxlength="7500" rows="4"></textarea></label>
                            @if ($service !== 'chat' && $service !== 'session')<p>For document support, you can share your file in the consultation chat.</p>@endif
                        @elseif ($flow === 'advice')
                            <label class="field">Subject<input name="subject" maxlength="200" required></label>
                            <label class="field">Question<textarea name="question" maxlength="5000" rows="5" required></textarea></label>
                        @elseif ($flow === 'review')
                            <label class="field">Document type
                                <select name="document_type" required>
                                    <option value="">Choose a document type</option>
                                    @foreach ($documentTypes as $type)
                                        <option value="{{ $type['name'] }}" data-subcategory="{{ $type['subcategory_id'] }}">{{ $type['name'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">Number of pages<input type="number" name="document_pages" min="1" max="100000" required></label>
                            <ul>
                                @foreach (['Fewer than 10 pages', '10 to 20 pages', 'More than 20 pages'] as $index => $band)
                                    <li>{{ $band }} · ₹{{ number_format($documentPrices[$index]['price_minor'] / 100, 2) }}</li>
                                @endforeach
                            </ul>
                            <label class="field">Upload your document<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></label>
                        @elseif ($flow === 'custom')
                            <input type="hidden" name="subcategory_id" value="{{ $custom['subcategory_id'] }}">
                            <input type="hidden" name="service_form_revision" value="{{ $custom['form_revision'] }}">
                            @foreach ($custom['fields'] as $field)
                                <label class="field">{{ $field['label'] }}
                                    @if (isset($field['options']))
                                        <select name="service_answers" required>
                                            <option value="">Select {{ strtolower($field['label']) }}</option>
                                            @foreach ($field['options'] as $option)
                                                <option value="{{ $option }}">{{ $option }} {{ $field['unit'] ?? '' }}</option>
                                            @endforeach
                                        </select>
                                    @elseif (($field['input'] ?? null) === 'pages')
                                        <input type="number" name="service_answers" min="1" max="100000" required>
                                    @elseif ($field['kind'] === 'description')
                                        <textarea name="service_answers" maxlength="2000" rows="4" @required($field['required'] ?? false)>{{ $field['default'] ?? '' }}</textarea>
                                    @else
                                        <input type="{{ in_array($field['input'] ?? null, ['tel', 'date', 'time'], true) ? $field['input'] : 'text' }}" name="service_answers" maxlength="500" value="{{ ($field['input'] ?? null) === 'contact_name' ? auth('customer-web')->user()?->name : ($field['default'] ?? '') }}" @required($field['required'] ?? false)>
                                    @endif
                                </label>
                            @endforeach
                            @if ($custom['allow_upload'])
                                <label class="field">Attach a document (optional)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"></label>
                            @endif
                            @if ($custom['payment_note'] ?? null)
                                <p role="note">{{ $custom['payment_note'] }}</p>
                            @endif
                        @elseif ($flow === 'analysis')
                            <label class="field">Upload a PDF or image<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required></label>
                        @elseif ($flow === 'drafting')
                            <label class="field">Document type<select name="draft_type" required></select></label>
                            <label class="field">What should the document cover?<textarea name="details" maxlength="2000" rows="5" required></textarea></label>
                        @elseif ($flow === 'ai')
                            @php($explain = request()->string('explain')->toString())
                            <label class="field">Question<textarea name="question" maxlength="4000" rows="4" required>{{ preg_match('/^(BNS|BNSS|BSA) Section \d+[A-Z]?$/', $explain) ? "Explain {$explain} in plain language. Describe what the legal provision covers." : '' }}</textarea></label>
                        @elseif ($flow === 'credits')
                            <label class="field">Credit package<select name="package_code" required></select></label>
                        @endif
                        @if (in_array($flow, ['advice', 'analysis', 'drafting', 'ai']))
                            <label class="field">Language<select name="language"><option value="en">English</option><option value="hi">Hindi</option></select></label>
                        @endif
                        @if (in_array($flow, ['analysis', 'review', 'custom', 'drafting', 'credits', 'chat', 'session']))
                            <label class="field">Coupon code (optional)<input name="coupon_code" maxlength="40"></label>
                        @endif
                        <p data-fee aria-live="polite"></p>
                        <button type="submit" class="button button-primary">{{ $flow === 'ai' ? 'Send question' : 'Review price and continue' }}</button>
                    </form>
                    @if ($flow === 'ai')<a class="text-link" href="{{ route('website.service', 'credits') }}">View AI credits ↗</a>@endif
                </section>
            @endif
            @if ($flow === 'orders')
                <section data-orders-panel><h2>Your consultations and orders</h2><p data-orders-loading role="status">Loading your activity…</p><div data-order-list></div></section>
                <section data-thread-panel hidden>
                    <h2 data-thread-title>Conversation</h2><p data-thread-status role="status"></p>
                    <div class="actions" data-consultation-actions hidden></div>
                    <div data-order-overview hidden></div>
                    <div class="thread" data-thread aria-live="polite"></div>
                    <form data-message hidden>
                        <label class="field">Message<textarea name="body" rows="3" maxlength="4000" required></textarea></label>
                        <button class="button button-primary">Send message</button>
                    </form>
                    <form data-attachment hidden>
                        <label class="field">Attach a document<input type="file" name="file" required></label>
                        <button class="button button-light">Send attachment</button>
                    </form>
                    <button type="button" class="button button-light" data-end-chat hidden>End consultation</button>
                </section>
            @endif
            <section class="checkout-panel" data-checkout hidden aria-labelledby="checkout-title">
                <h2 id="checkout-title">Review your payment</h2>
                <p>Amount due · <output data-checkout-total></output></p>
                <div data-stripe-card class="stripe-card" hidden></div>
                <button type="button" class="button button-primary" data-pay>Pay securely</button>
                <a class="text-link" href="{{ route('website.service', 'orders') }}">View orders and payment status</a>
            </section>
            <div class="actions">
                <a class="button button-light" href="{{ route('website.services') }}">All services</a>
                <a class="button button-light" href="{{ route('website.service', 'orders') }}">My orders</a>
                <form method="post" action="{{ route('website.sign-out') }}">@csrf<button class="button button-light">Sign out</button></form>
            </div>
        </div>
        @push('scripts')
            <script type="module" src="{{ asset('assets/lawqik-services.js') }}"></script>
        @endpush
    @endguest
</div>
@endsection
