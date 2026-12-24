@extends('layouts.admin')

@section('title', 'API settings')

@section('content')
    @php
        $fields = $groups->collapse()->keyBy('key');
        $sections = [
            'google_auth' => [
                'title' => 'Google sign-in',
                'help' => 'Configure the Google OAuth client and its callback URL.',
                'fields' => ['google.client_id', 'google.client_secret', 'google.redirect_uri'],
            ],
            'sms' => [
                'title' => 'OTP delivery',
                'help' => 'Configure the SMS gateway for account verification and recovery codes. Email codes use the Email delivery settings.',
                'fields' => ['otp.sms_endpoint', 'otp.sms_api_key'],
            ],
            'object_cloud' => [
                'title' => 'Cloud storage',
                'help' => 'Choose where new files are stored. Keep the original storage credentials available for existing files.',
                'selector' => 'object_cloud.driver',
                'providers' => [
                    'local' => ['object_cloud.root', 'object_cloud.url'],
                    's3' => ['object_cloud.key', 'object_cloud.secret', 'object_cloud.region', 'object_cloud.bucket', 'object_cloud.url', 'object_cloud.endpoint'],
                    'cloudinary' => ['object_cloud.cloudinary_cloud', 'object_cloud.cloudinary_key', 'object_cloud.cloudinary_secret'],
                ],
            ],
            'smtp' => [
                'title' => 'Email delivery',
                'help' => 'Choose the provider that sends email, including verification and recovery codes.',
                'selector' => 'smtp.mailer',
                'fields' => ['smtp.from_address', 'smtp.from_name'],
                'providers' => [
                    'smtp' => ['smtp.host', 'smtp.port', 'smtp.username', 'smtp.password', 'smtp.encryption'],
                    'postmark' => ['mail.postmark_key'],
                    'resend' => ['mail.resend_key'],
                ],
                'notes' => [
                    'smtp' => 'Use STARTTLS on port 587 or implicit TLS on port 465, according to your mail provider.',
                    'log' => 'Log mode records email in the application logs. It does not deliver messages.',
                ],
            ],
            'push' => [
                'title' => 'Firebase push',
                'help' => 'Set up Firebase Cloud Messaging for Android notifications. Use the Firebase app IDs for the client and lawyer registrations.',
                'fields' => ['push.delivery', 'push.firebase_project', 'push.sender', 'push.android_key', 'push.customer_app', 'push.lawyer_app', 'push.firebase_account'],
            ],
            'reverb' => [
                'title' => 'Real-time updates',
                'help' => 'Choose how LawQik broadcasts live updates while users are in the app.',
                'selector' => 'push.provider',
                'providers' => [
                    'reverb' => ['push.app_id', 'push.app_key', 'push.app_secret', 'push.host', 'push.port', 'push.scheme'],
                ],
            ],
            'payments' => [
                'title' => 'Payments',
                'help' => 'Choose the default payment gateway and fill in its credentials.',
                'selector' => 'payments.default_gateway',
                'fields' => ['payments.currency'],
                'providers' => [
                    'cashfree' => ['payments.cashfree_mode', 'payments.cashfree_app_id', 'payments.cashfree_secret'],
                    'razorpay' => ['payments.razorpay_key_id', 'payments.razorpay_key_secret', 'payments.razorpay_webhook_secret'],
                    'stripe' => ['payments.stripe_key', 'payments.stripe_webhook_secret'],
                ],
            ],
            'ai' => [
                'title' => 'AI consulting',
                'fields' => $groups['ai']->pluck('key')->all(),
            ],
            'other' => [
                'title' => 'Other integrations',
                'fields' => ['document_extraction.url', 'document_extraction.api_key', 'webrtc.turn_url', 'webrtc.turn_secret', 'integrations.slack_token'],
            ],
        ];
        $activeSection = old('section', session('api_settings_section', 'google_auth'));
    @endphp

    <div class="mb-4">
        <h1 class="page-title h3 mb-1">API settings</h1>
        <p class="page-subtitle mb-0">Choose a service to configure. Each form saves independently.</p>
    </div>

    <nav class="nav nav-pills flex-wrap gap-2 mb-3" aria-label="API settings sections" data-settings-nav
         data-active-section="{{ is_string($activeSection) && isset($sections[$activeSection]) ? $activeSection : 'google_auth' }}">
        @foreach ($sections as $section => $definition)
            <a class="nav-link" href="#{{ $section }}">{{ $definition['title'] }}</a>
        @endforeach
    </nav>

    @foreach ($sections as $section => $definition)
        <section class="admin-card p-4 mb-3" id="{{ $section }}" data-settings-section aria-labelledby="{{ $section }}-title">
            <h2 class="h5 mb-2" id="{{ $section }}-title">{{ $definition['title'] }}</h2>
            @isset($definition['help'])
                <p class="text-muted small mb-4">{{ $definition['help'] }}</p>
            @endisset

            @error($section)
                <div class="alert alert-danger" role="alert">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('admin.api-settings.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="section" value="{{ $section }}">

                @isset($definition['selector'])
                    <div data-provider-selector>
                        @include('admin.api-settings.field', ['setting' => $fields[$definition['selector']], 'section' => $section])
                    </div>
                @endisset

                <div class="row">
                    @foreach ($definition['fields'] ?? [] as $key)
                        @include('admin.api-settings.field', ['setting' => $fields[$key], 'section' => $section])
                    @endforeach
                </div>

                @foreach ($definition['providers'] ?? [] as $provider => $keys)
                    @continue(! in_array($provider, $fields[$definition['selector']]['options'], true))
                    <fieldset data-provider="{{ $provider }}" class="mb-2">
                        <legend class="h6 mb-3">{{ match ($provider) {
                            's3' => 'S3-compatible storage',
                            'smtp' => 'SMTP server',
                            default => ucfirst($provider),
                        } }}</legend>
                        @isset($definition['notes'][$provider])
                            <p class="small text-muted">{{ $definition['notes'][$provider] }}</p>
                        @endisset
                        @if ($provider === 'cloudinary')
                            <p class="small text-muted">Use the copy icon for the actual API credentials. Saving tests a private upload, download and deletion before switching storage.</p>
                        @endif
                        @if ($provider === 'cashfree')
                            <p class="small text-muted text-break">Set this URL for Cashfree payment success and refund status webhooks using API version 2025-01-01.
                                <code>{{ secure_url('/api/v1/webhooks/payments/cashfree') }}</code>
                            </p>
                        @endif
                        <div class="row">
                            @foreach ($keys as $key)
                                @include('admin.api-settings.field', ['setting' => $fields[$key], 'section' => $section.'-'.$provider])
                            @endforeach
                        </div>
                        @if ($provider === 'cloudinary')
                            <button class="btn btn-outline-navy mb-3" type="submit" name="cloudinary_check" value="1">Test Cloudinary without saving</button>
                        @endif
                    </fieldset>
                @endforeach

                @foreach ($definition['notes'] ?? [] as $provider => $note)
                    @unless(isset($definition['providers'][$provider]))
                        <p class="small text-muted" data-provider="{{ $provider }}">{{ $note }}</p>
                    @endunless
                @endforeach

                <button class="btn btn-gold" type="submit">Save {{ strtolower($definition['title']) }}</button>
            </form>
        </section>
    @endforeach
@endsection

@push('scripts')
    <script>
        (() => {
            const nav = document.querySelector('[data-settings-nav]');
            const sections = [...document.querySelectorAll('[data-settings-section]')];
            const links = [...nav.querySelectorAll('a')];

            function showSection() {
                const hash = location.hash.slice(1);
                const active = sections.some(section => section.id === hash) ? hash : nav.dataset.activeSection;

                sections.forEach(section => section.hidden = section.id !== active);
                links.forEach(link => {
                    const selected = link.hash === '#' + active;
                    link.classList.toggle('active', selected);
                    if (selected) link.setAttribute('aria-current', 'location');
                    else link.removeAttribute('aria-current');
                });
            }

            sections.forEach(section => {
                const selector = section.querySelector('[data-provider-selector] select');
                if (!selector) return;

                function showProvider() {
                    section.querySelectorAll('[data-provider]').forEach(panel => {
                        panel.hidden = panel.dataset.provider !== selector.value;
                        if (panel instanceof HTMLFieldSetElement) panel.disabled = panel.hidden;
                    });
                }

                selector.addEventListener('change', showProvider);
                showProvider();
            });

            window.addEventListener('hashchange', showSection);
            showSection();
        })();
    </script>
@endpush
