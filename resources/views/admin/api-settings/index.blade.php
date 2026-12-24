@extends('layouts.admin')

@section('title', 'API settings')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">API settings</h1>
        <p class="page-subtitle mb-0">SMTP, AI consulting, object cloud, push, Google auth, payments and other integrations. Secrets are encrypted at rest and never shown after saving.</p>
    </div>

    <div class="row g-3">
        @foreach ($groups as $group => $items)
            <div class="col-lg-6" id="{{ $group }}" style="scroll-margin-top: 90px">
                <div class="admin-card p-4 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="mb-0">{{ $group === 'smtp' ? 'SMTP email & verification codes' : str_replace('_', ' ', ucfirst($group)) }}</h5>
                        <span class="badge badge-admin badge-info">{{ count($items) }} setting(s)</span>
                    </div>

                    @if ($group === 'object_cloud')
                        <div class="alert alert-info small">
                            <strong>Cloudinary storage</strong>
                            <p class="mb-1">Select Cloudinary. Use the copy icon beside API secret in Cloudinary. Do not paste the hidden value (**********). Saving tests a private upload, download and deletion before switching. Public images use Cloudinary URLs. Legal files are encrypted.</p>
                            Only new uploads move to Cloudinary. Keep the original cloud credentials and LawQik application key available for existing files.
                        </div>
                        @error('object_cloud')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    @endif
                    @if ($group === 'payments')
                        <div class="alert alert-info small text-break">
                            <strong>Cashfree payment setup</strong>
                            <p class="mb-1">Whitelist your website in Cashfree. Enable payment success and refund status webhooks using API version 2025-01-01. Use this endpoint for both.</p>
                            <code>{{ secure_url('/api/v1/webhooks/payments/cashfree') }}</code>
                        </div>
                        @error('payments')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    @endif
                    @if ($group === 'smtp')
                        <p class="small text-muted">Select smtp for profile verification. Enter your provider’s host, credentials and approved sender. Use smtp for STARTTLS (usually port 587) or smtps for implicit TLS (usually 465). Codes expire after 10 minutes.</p>
                    @endif
                    <form method="POST" action="{{ route('admin.api-settings.update') }}">
                        @csrf
                        @method('PUT')

                        @foreach ($items as $setting)
                            <div class="mb-3">
                                <label class="form-label" for="setting-{{ $loop->parent->index }}-{{ $loop->index }}">{{ $setting['label'] }}</label>
                                @if ($setting['key'] === 'push.firebase_account')
                                    <textarea class="form-control" rows="4"
                                        id="setting-{{ $loop->parent->index }}-{{ $loop->index }}"
                                        name="settings[push][firebase_account]"
                                        autocomplete="off" spellcheck="false"
                                        placeholder="{{ $setting['configured'] ? 'Leave blank to keep current credentials' : 'Paste the Firebase service account JSON' }}"></textarea>
                                @elseif (in_array($group,['payments','object_cloud']) && !empty($setting['options']))
                                    <select class="form-select" id="setting-{{ $loop->parent->index }}-{{ $loop->index }}" name="settings[{{ $group }}][{{ $setting['field'] }}]">
                                        @foreach($setting['options'] as $option)
                                            <option value="{{ $option }}" @selected($setting['display_value']===$option)>{{ ucfirst($option) }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($setting['secret'])
                                    <input
                                        class="form-control"
                                        id="setting-{{ $loop->parent->index }}-{{ $loop->index }}"
                                        name="settings[{{ explode('.', $setting['key'], 2)[0] }}][{{ $setting['field'] }}]"
                                        type="password"
                                        value=""
                                        autocomplete="new-password"
                                        placeholder="{{ $setting['configured'] ? 'Leave blank to keep current value' : 'Not configured' }}"
                                    >
                                @else
                                    <input
                                        class="form-control"
                                        id="setting-{{ $loop->parent->index }}-{{ $loop->index }}"
                                        name="settings[{{ explode('.', $setting['key'], 2)[0] }}][{{ $setting['field'] }}]"
                                        type="text"
                                        value="{{ old('settings.'.$setting['key'], $setting['display_value']) }}"
                                        @if (! empty($setting['options'])) list="options-{{ $loop->parent->index }}-{{ $loop->index }}" @endif
                                    >
                                    @if (! empty($setting['options']))
                                        <datalist id="options-{{ $loop->parent->index }}-{{ $loop->index }}">
                                            @foreach ($setting['options'] as $option)
                                                <option value="{{ $option }}"></option>
                                            @endforeach
                                        </datalist>
                                    @endif
                                @endif
                                @if (in_array($setting['key'], ['object_cloud.cloudinary_secret', 'object_cloud.cloudinary_key'], true) && preg_match('/^[*•●\s]+$/u', (string) config($setting['config'])))
                                    <div class="form-text text-danger">Replace the saved masking characters with the actual credential.</div>
                                @elseif ($setting['secret'] && $setting['configured'])
                                    <div class="form-text">Current value: ••••••••</div>
                                @endif
                                <div class="form-text">{{ $setting['description'] }}</div>
                            </div>
                        @endforeach

                        <button class="btn btn-gold">Save {{ str_replace('_', ' ', $group) }} settings</button>
                        @if($group==='object_cloud')
                            <button class="btn btn-outline-navy mt-2" type="submit" name="cloudinary_check" value="1">Test Cloudinary without saving</button>
                        @endif
                    </form>
                </div>
            </div>
        @endforeach
    </div>
@endsection
