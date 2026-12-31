@extends('layouts.website')

@section('title', $profile->display_name.' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="advocate-status {{ $profile->isOnline() ? 'is-live' : '' }}">{{ $profile->isOnline() ? 'Online now' : 'Verified advocate' }}</p>
    @php($avatar = $profile->user?->avatar)
    @if ($avatar && ! $avatar->is_private)
        @php($photo = App\Http\Controllers\WebsiteController::publicAssetUrl(str_starts_with($avatar->disk_path,'https://') ? $avatar->disk_path : '/'.ltrim($avatar->disk_path, '/')))
        @if ($photo)<img class="advocate-avatar" src="{{ $photo }}" width="50" height="50" alt="">@endif
    @endif
    <h1>{{ $profile->display_name }}</h1>
    <p>{{ collect([$profile->courtDistrict?->name ?? $profile->practiceCity?->district?->name ?? $profile->practiceCity?->name, $profile->practiceState?->name ?? $profile->courtDistrict?->state?->name, $profile->experience_years.' years of experience'])->filter()->unique()->implode(' · ') }}</p>
</div></section>
<div class="shell page-content"><div class="readable">
    @if ($profile->bio)<p class="prose">{{ $profile->bio }}</p>@endif
    @if ($profile->public_phone)<p>Public business phone · {{ $profile->public_phone }}</p>@endif
    @if ($profile->reviews_count > 0)<p>★ {{ number_format((float) $profile->average_rating, 1) }} from {{ $profile->reviews_count }} {{ \Illuminate\Support\Str::plural('review', $profile->reviews_count) }}</p>@endif
    @php($practice = $profile->expertise->where('is_active', true)->pluck('subcategory.name')->filter()->unique())
    @if ($practice->isNotEmpty())
        <h3>Practice areas</h3>
        <div class="tags">@foreach ($practice as $area)<span class="tag">{{ $area }}</span>@endforeach</div>
    @endif
    @php($courts = collect($profile->practice_courts)->map(fn ($court) => ['supreme' => 'Supreme Court', 'high' => 'High Court', 'district' => 'District Court'][$court] ?? null)->filter())
    @if ($courts->isNotEmpty())
        <h3>Court practice</h3>
        <div class="tags">@foreach ($courts as $court)<span class="tag">{{ $court }}</span>@endforeach</div>
    @endif
    @if ($profile->languages->isNotEmpty())
        <h3>Languages</h3>
        <p>{{ $profile->languages->pluck('language_code')->map(fn ($code) => class_exists(Locale::class) ? (Locale::getDisplayLanguage($code, 'en') ?: $code) : $code)->implode(', ') }}</p>
    @endif
    @php($modes = array_intersect(['chat', 'voice', 'video'], $profile->consultation_modes ?? ['chat', 'voice', 'video']))
    @if ($modes)
        <h3>Consultation options</h3>
        <div class="actions">
            @foreach ($modes as $mode)
                @continue($mode === 'chat' && (!$profile->isOnline() || !$profile->accepts_instant))
                <a class="button {{ $mode === 'chat' ? 'button-primary' : 'button-light' }}" href="{{ $mode === 'chat' ? route('website.service', ['service' => 'chat', 'lawyer' => $profile->id]) : route('website.app', ['service' => 'consultation', 'lawyer' => $profile->display_name, 'mode' => $mode]) }}">
                    {{ ['chat' => 'Chat online · Consult now', 'voice' => 'Audio call · Get the app', 'video' => 'Video call · Get the app'][$mode] }} <span aria-hidden="true">↗</span>
                </a>
            @endforeach
            @if (in_array('chat', $modes, true))<a class="button button-light" href="{{ route('website.service', ['service' => 'session', 'lawyer' => $profile->id]) }}">Schedule a chat</a>@endif
        </div>
    @endif
    @auth('customer-web')
        <button class="button button-light" type="button" data-save-lawyer="{{ url('/customer/data/saved-lawyers/'.$profile->id) }}" aria-pressed="{{ $saved ? 'true' : 'false' }}">{{ $saved ? 'Lawyer saved' : 'Save lawyer' }}</button>
        <p data-save-feedback role="status"></p>
    @endauth
    @if ($reviews->isNotEmpty())
        <h2>Client reviews</h2>
        @foreach ($reviews as $review)
            <article class="listing-card">
                <h3>{{ $review->rating }} out of 5</h3>
                @if ($review->comment)<p class="prose">{{ $review->comment }}</p>@endif
                <time datetime="{{ $review->created_at->toIso8601String() }}">{{ $review->created_at->format('j M Y') }}</time>
            </article>
        @endforeach
        {{ $reviews->links('website-pagination') }}
    @endif
    <p><a class="text-link" href="{{ route('website.lawyers') }}">← Back to lawyer directory</a></p>
</div></div>
@endsection
 
