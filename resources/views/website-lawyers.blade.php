@extends('layouts.website')

@section('title', 'Lawyers online | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> LAWYER DIRECTORY</p>
    <h1>Lawyers online</h1>
    <p>Search approved advocate profiles by name, city, or area of practice.</p>
</div></section>
<div class="shell page-content">
    <form class="filter-form directory-filters" action="{{ route('website.lawyers') }}" method="get">
        <label class="field">Name, city, or practice area<input name="q" type="search" maxlength="120" value="{{ old('q', $filters['q'] ?? '') }}" placeholder="e.g. Property, Delhi"></label>
        <label class="field">Consultation mode
            <select name="mode">
                <option value="">Any mode</option>
                @foreach (['chat' => 'Chat', 'voice' => 'Voice call', 'video' => 'Video call'] as $mode => $label)
                    <option value="{{ $mode }}" @selected(old('mode', $filters['mode'] ?? '') === $mode)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @foreach ([
            'category_id' => ['Practice area', $categories->pluck('name', 'id')],
            'state_id' => ['State', $states->pluck('name', 'id')],
            'district_id' => ['District', $districts->mapWithKeys(fn ($district) => [$district->id => $district->name.' · '.$district->state?->name])],
            'court' => ['Court', ['supreme' => 'Supreme Court', 'high' => 'High Court', 'district' => 'District Court']],
            'sort' => ['Sort by', ['rating' => 'Top rated', 'experience' => 'Most experienced']],
        ] as $key => [$label, $options])
            <label class="field">{{ $label }}
                <select name="{{ $key }}">
                    <option value="">{{ $key === 'sort' ? 'Recommended' : 'Any' }}</option>
                    @foreach ($options as $value => $text)
                        <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <label class="directory-online"><input type="checkbox" name="online_only" value="1" @checked($filters['online_only'] ?? false)> Online now only</label>
        <button class="button button-primary">Search lawyers <span aria-hidden="true">→</span></button>
    </form>
    @if ($errors->any())
        <p class="notice notice-error result-summary" role="alert">{{ $errors->first() }}</p>
    @endif
    @if ($lawyers === null)
        <p class="notice result-summary">The directory is temporarily unavailable. Please try again shortly.</p>
    @elseif ($lawyers->isEmpty())
        <p class="notice result-summary">No lawyers match these filters. Try a different search or <a class="text-link" href="{{ route('website.lawyers') }}">clear your filters</a>.</p>
    @else
        <p class="result-summary">{{ $lawyers->total() }} {{ \Illuminate\Support\Str::plural('lawyer', $lawyers->total()) }} found</p>
        <div class="directory-grid">
            @foreach ($lawyers as $lawyer)
                <a class="listing-card" href="{{ route('website.lawyer', ['lawyer' => $lawyer->id, 'mode' => $filters['mode'] ?? null]) }}">
                    @php($avatar = $lawyer->user?->avatar)
                    @if ($avatar && ! $avatar->is_private)
                        @php($photo = App\Http\Controllers\WebsiteController::publicAssetUrl(str_starts_with($avatar->disk_path, 'https://') ? $avatar->disk_path : '/'.ltrim($avatar->disk_path, '/')))
                        @if ($photo)<img class="advocate-avatar" src="{{ $photo }}" width="50" height="50" alt="" loading="lazy">@endif
                    @endif
                    <span class="advocate-status {{ $lawyer->isOnline() ? 'is-live' : '' }}">{{ $lawyer->isOnline() ? 'Online now' : 'Verified advocate' }}</span>
                    <h3>{{ $lawyer->display_name }}</h3>
                    <p>{{ collect([$lawyer->courtDistrict?->name ?? $lawyer->practiceCity?->district?->name ?? $lawyer->practiceCity?->name, $lawyer->practiceState?->name ?? $lawyer->courtDistrict?->state?->name, $lawyer->experience_years.' years of experience'])->filter()->unique()->implode(' · ') }}</p>
                    @php($practice = $lawyer->expertise->where('is_active', true)->pluck('subcategory.name')->filter()->unique()->take(3))
                    @if ($practice->isNotEmpty())<p>{{ $practice->implode(' · ') }}</p>@endif
                    @if ($lawyer->reviews_count > 0)<p>★ {{ number_format((float) $lawyer->average_rating, 1) }} ({{ $lawyer->reviews_count }})</p>@endif
                    <span class="text-link">View profile <span aria-hidden="true">↗</span></span>
                </a>
            @endforeach
        </div>
    @endif
    @if ($lawyers?->hasPages())
        <nav class="pagination-simple" aria-label="Lawyer results pages">
            @if ($lawyers->previousPageUrl())<a class="button button-light" href="{{ $lawyers->previousPageUrl() }}">← Previous</a>@endif
            @if ($lawyers->nextPageUrl())<a class="button button-light" href="{{ $lawyers->nextPageUrl() }}">Next →</a>@endif
        </nav>
    @endif
</div>
@endsection
 
