@extends('layouts.admin')
@section('title', ucfirst($app).' app customisation')
@section('content')
    <h1 class="page-title h3 mb-4">{{ ucfirst($app) }} app customisation</h1>
    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <form class="admin-card p-4" method="POST" action="{{ route('admin.apps.save', $app) }}">
                @csrf
                @method('PUT')
                <h2 class="h5 mb-3">Support contacts and social links</h2>
                <label class="form-label" for="support-email">Email address</label>
                <input id="support-email" class="form-control mb-2" type="email" name="email" value="{{ old('email', $contacts['email'] ?? '') }}">
                @error('email')<p class="text-danger">{{ $message }}</p>@enderror
                <label class="form-label" for="support-phone">WhatsApp number with country code</label>
                <input id="support-phone" class="form-control mb-3" type="tel" name="whatsapp" value="{{ old('whatsapp', $contacts['whatsapp'] ?? '') }}">
                @error('whatsapp')<p class="text-danger">{{ $message }}</p>@enderror
                <hr class="my-4">
                <p class="small text-muted">Add full public profile URLs. Empty fields are hidden in the app.</p>
                @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x' => 'X'] as $key => $label)
                    <label class="form-label" for="social-{{ $key }}">{{ $label }} URL</label>
                    <input id="social-{{ $key }}" class="form-control mb-2" type="url" name="{{ $key }}" value="{{ old($key, $contacts[$key] ?? '') }}" placeholder="https://…">
                    @error($key)<p class="text-danger">{{ $message }}</p>@enderror
                @endforeach
                @if ($app === 'client')
                    <label class="form-label" for="client-download-url">Customer app download URL</label>
                    <input id="client-download-url" class="form-control mb-2" type="url" name="download_url"
                        value="{{ old('download_url', $contacts['download_url'] ?? '') }}" placeholder="https://…">
                    <div class="form-text">Used by the website when customers choose an audio or video consultation.</div>
                    @error('download_url')<p class="text-danger">{{ $message }}</p>@enderror
                @endif
                <button class="btn btn-gold mt-2">Save links and contacts</button>
            </form>
        </div>
        <div class="col-12 col-xl-5">
            <section class="admin-card p-4">
                <h2 class="h5">Home carousel</h2>
                <p>Upload images, set their order and schedule when they appear.</p>
                <a class="btn btn-outline-navy" href="{{ route('admin.banners.index', ['placement' => $app === 'client' ? 'home' : 'lawyer_home']) }}">Manage carousel</a>
                @if ($app === 'client')
                    <a class="btn btn-outline-navy" href="{{ route('admin.banners.index', ['placement' => 'news']) }}">Manage Updates carousel</a>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a class="btn btn-outline-navy" href="{{ route('admin.banners.index', ['placement' => 'website_hero']) }}">Website hero images</a>
                        <a class="btn btn-outline-navy" href="{{ route('admin.banners.index', ['placement' => 'website_banner']) }}">Website banners</a>
                    </div>
                @endif
            </section>
        </div>
    </div>
    @if ($app === 'client')
        <form class="admin-card p-4 mt-3" method="POST" action="{{ route('admin.apps.document-pricing') }}">
            @csrf
            @method('PUT')
            <h2 class="h5">Document review pricing</h2>
            <p>Set the customer total in rupees, including tax. The platform margin is a percentage of the pre-tax amount.</p>
            @foreach (['1–9 pages', '10–20 pages', '21+ pages'] as $index => $label)
                <fieldset class="row g-2 mb-3">
                    <legend class="h6">{{ $label }}</legend>
                    <label class="col-md-6">Customer total (₹)
                        <input class="form-control" name="bands[{{ $index }}][price]" type="number" step="0.01" min="0.01" max="1000000" required value="{{ old("bands.$index.price", $documentPricing[$index]['price_minor'] / 100) }}">
                        @error("bands.$index.price")<span class="text-danger">{{ $message }}</span>@enderror
                    </label>
                    <label class="col-md-6">Platform margin (%)
                        <input class="form-control" name="bands[{{ $index }}][margin]" type="number" step="0.01" min="0" max="100" required value="{{ old("bands.$index.margin", $documentPricing[$index]['margin_bps'] === null ? '' : $documentPricing[$index]['margin_bps'] / 100) }}">
                        @error("bands.$index.margin")<span class="text-danger">{{ $message }}</span>@enderror
                    </label>
                </fieldset>
            @endforeach
            <button class="btn btn-gold">Save review prices</button>
        </form>
        <form class="admin-card p-4 mt-3" id="document-types" method="POST" action="{{ route('admin.apps.document-types') }}">
            @csrf
            @method('PUT')
            <h2 class="h5">Document types</h2>
            <p>Choose the types clients can request and the expertise used for instant review. Removing all types pauses new document requests.</p>
            @php($rows = array_values(old('types', $documentTypes)))
            <input type="hidden" name="type_count" value="{{ count($rows) }}">
            @foreach ($errors->get('types*') as $messages)
                <p class="text-danger">{{ implode(' ', $messages) }}</p>
            @endforeach
            <div id="document-rows">
                @foreach ($rows as $index => $row)
                    @include('admin.administration.document-type-row')
                @endforeach
            </div>
            <template id="document-template">
                @include('admin.administration.document-type-row', ['index' => 'NEW', 'row' => []])
            </template>
            <div class="d-flex gap-2 mt-2">
                <button type="button" class="btn btn-outline-navy" id="add-document">Add document type</button>
                <button class="btn btn-gold">Save document types</button>
            </div>
        </form>
        <script data-admin-page>
            (() => {
                const form = document.getElementById('document-types');
                const rows = document.getElementById('document-rows');
                let next = rows.childElementCount;
                document.getElementById('add-document').addEventListener('click', () => {
                    const row = document.getElementById('document-template').content.cloneNode(true);
                    for (const field of row.querySelectorAll('[name]')) {
                        field.name = field.name.replace('[NEW]', '[' + next + ']');
                    }
                    next++;
                    rows.append(row);
                    rows.lastElementChild.querySelector('input').focus();
                });
                rows.addEventListener('click', event => {
                    if (event.target.matches('[data-remove-type]')) event.target.closest('.row').remove();
                });
                form.addEventListener('submit', () => {
                    form.elements.type_count.value = rows.childElementCount;
                });
            })();
        </script>
        <form class="admin-card p-4 mt-3" method="POST" action="{{ route('admin.apps.service-cards') }}">
            @csrf
            @method('PUT')
            <h2 class="h5">Client service cards</h2>
            <p class="small text-muted">Change labels, visibility and order within each group. Hiding a card removes its shortcut from Home, More Services and search. It does not disable existing bookings or change prices.</p>
            @foreach ($errors->get('cards.*') as $messages)
                <p class="text-danger">{{ implode(' ', $messages) }}</p>
            @endforeach
            @foreach (config('client_services') as $group => $services)
                <h3 class="h6 mt-4">{{ $group }}</h3>
                @foreach ($services as $name)
                    @php($key = \Illuminate\Support\Str::slug($name))
                    <div class="row align-items-center g-2 mb-2">
                        <div class="col-12 col-md-4"><label for="label-{{ $key }}">{{ $name }}</label></div>
                        <div class="col-6 col-md-4">
                            <input class="form-control form-control-sm" id="label-{{ $key }}" name="cards[{{ $key }}][label]" maxlength="30" placeholder="{{ $name }}" value="{{ old('cards.'.$key.'.label', $cards[$name]['label'] ?? $name) }}">
                        </div>
                        <div class="col-3 col-md-2">
                            <input class="form-control form-control-sm" aria-label="{{ $name }} position" type="number" min="1" max="99" required name="cards[{{ $key }}][position]" value="{{ old('cards.'.$key.'.position', $cards[$name]['position'] ?? $loop->iteration) }}">
                        </div>
                        <div class="col-3 col-md-2">
                            <input type="hidden" name="cards[{{ $key }}][active]" value="0">
                            <label><input type="checkbox" name="cards[{{ $key }}][active]" value="1" @checked(old('cards.'.$key.'.active', $cards[$name]['active'] ?? true))> Show</label>
                        </div>
                    </div>
                @endforeach
            @endforeach
            <button class="btn btn-gold mt-3">Save service cards</button>
        </form>
    @endif
@endsection
