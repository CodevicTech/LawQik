@extends('layouts.admin')

@section('title', ($record ? 'Edit ' : 'Add ').$config['singular'])

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $record ? 'Edit' : 'Add' }} {{ $config['singular'] }}</h1>
        <p class="page-subtitle mb-0">{{ $config['title'] }}</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" enctype="{{ $config['resource'] === 'banners' ? 'multipart/form-data' : 'application/x-www-form-urlencoded' }}" action="{{ $record ? route('admin.'.$config['resource'].'.update', $record) : route('admin.'.$config['resource'].'.store') }}">
            @if ($config['resource'] === 'pages')
                <p class="form-text">To show a policy in the client app, publish a page with the slug <code>terms-and-conditions</code>, <code>privacy-policy</code>, or <code>refund-and-cancellation-policy</code>. Enter the policy as plain text with blank lines between sections.</p>
            @endif
            @csrf
            @if ($record)
                @method('PUT')
            @endif

            <div class="row g-3">
                @foreach ($config['fields'] as $field)
                    @php
                        $value = old($field, $record?->{$field});
                        if (in_array($field, ['starts_at', 'ends_at'], true) && $value instanceof \Carbon\CarbonInterface) {
                            $value = $value->format('Y-m-d\TH:i');
                        }
                    @endphp

                    @if ($config['resource'] === 'banners' && $field === 'image_url')
                        <div class="col-12">
                            <label class="form-label" for="image_file">Banner image upload</label>
                            <input class="form-control" type="file" id="image_file" name="image_file" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text">JPG, PNG or WebP up to 2 MB. Leave blank to keep the existing image.</div>
                            <div class="form-text">For Client home, use 1600 × 900 px (16:9). Keep important text inside the edges. Active uploads replace the default slides in sort order.</div>
                            <div class="form-text">In Link URL, use <code>lawqik://consult</code>, <code>lawqik://review</code> or <code>lawqik://ask</code> to open a client form, or enter an HTTPS link.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="image_url">Or image URL</label>
                            <input class="form-control" id="image_url" name="image_url" value="{{ $value }}" maxlength="500">
                            @if ($record?->image_url)
                                <div class="form-text">Current: <a href="{{ $record->image_url }}" target="_blank" rel="noopener">{{ $record->image_url }}</a></div>
                            @endif
                        </div>
                    @elseif ($field === 'placement' && $config['resource'] === 'banners')
                        <div class="col-md-6">
                            <label class="form-label" for="placement">Display on</label>
                            <select class="form-select" name="placement" id="placement">
                                @foreach (['home'=>'Client home', 'lawyer_home'=>'Lawyer home', 'news'=>'Client updates', 'website_hero'=>'Website hero image', 'website_banner'=>'Website homepage banner', 'app_home'=>'App home (legacy)', 'checkout'=>'Checkout', 'category'=>'Category'] as $key => $label)
                                    <option value="{{ $key }}" @selected(($value ?? request('placement', 'home')) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif (in_array($field, $config['booleans'] ?? [$config['boolean']], true))
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked((bool) $value)>
                                <label class="form-check-label" for="{{ $field }}">{{ $field === 'is_published' ? 'Published' : str_replace('_', ' ', ucfirst($field)) }}</label>
                            </div>
                        </div>
                    @elseif (in_array($field, ['description', 'answer', 'body'], true))
                        <div class="col-12">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <textarea class="form-control" id="{{ $field }}" name="{{ $field }}" rows="{{ $field === 'body' ? 10 : 4 }}" @required($field !== 'description')>{{ $value }}</textarea>
                        </div>
                    @elseif ($field === 'discount_type')
                        <div class="col-md-6">
                            <label class="form-label" for="discount_type">Discount type</label>
                            <select class="form-select" id="discount_type" name="discount_type" required>
                                <option value="percent" @selected($value === 'percent')>Percentage</option>
                                <option value="fixed" @selected($value === 'fixed')>Fixed amount</option>
                            </select>
                        </div>
                    @elseif (in_array($field, ['placement', 'applies_to_service', 'customer_group', 'language'], true))
                        @php
                            $choices = match ($field) {
                                'placement' => ['home', 'app_home', 'category', 'checkout'],
                                'applies_to_service' => ['all', 'consultation', 'written_advice', 'document_analysis', 'drafting', 'ai_credits'],
                                'language' => ['en', 'hi'],
                                default => ['all', 'new', 'returning'],
                            };
                            $defaultChoice = $field === 'customer_group' || $field === 'applies_to_service' ? 'all' : null;
                        @endphp
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <select class="form-select" id="{{ $field }}" name="{{ $field }}" @required($field === 'placement' || $field === 'language')>
                                @foreach ($choices as $option)
                                    <option value="{{ $option }}" @selected(($value ?? $defaultChoice) === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif (in_array($field, ['starts_at', 'ends_at'], true))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" type="datetime-local" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}">
                        </div>
                    @elseif (in_array($field, ['discount_value', 'max_discount_minor', 'min_order_minor', 'usage_limit', 'per_user_limit', 'sort_order', 'category_id', 'minimum_quantity', 'campaign_budget_minor'], true))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_minor', ' (₹)', str_replace('_', ' ', ucfirst($field))) }}</label>
                            <input class="form-control" type="number" min="0" step="1" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}">
                        </div>
                    @else
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}" @required(! in_array($field, ['subtitle', 'link_url', 'meta_title', 'meta_description'], true))>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">{{ $record ? 'Save changes' : 'Create' }}</button>
                <a href="{{ route('admin.'.$config['resource'].'.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
