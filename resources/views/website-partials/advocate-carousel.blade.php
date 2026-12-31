<div class="section-heading">
    <div>
        <h2 id="home-advocates-title">{{ $advocates->contains('is_live', true) ? 'Advocates online now' : 'Meet our advocates' }}</h2>
        <p>{{ $advocates->contains('is_live', true) ? 'See who’s online or browse profiles to plan a consultation.' : 'Browse verified profiles and check their consultation options.' }}</p>
    </div>
    <a class="button button-light" href="{{ route('website.lawyers') }}">View all advocates <span aria-hidden="true">↗</span></a>
</div>
@if ($advocates->isEmpty())
    <p>No advocate profiles are available right now.</p>
@else
    <div class="advocate-track" data-advocate-track tabindex="0" aria-label="Advocate profiles">
        @foreach ($advocates as $advocate)
            @php
                $avatar = $advocate->user?->avatar;
                $photo = $avatar && ! $avatar->is_private
                    ? App\Http\Controllers\WebsiteController::publicAssetUrl(str_starts_with($avatar->disk_path,'https://') ? $avatar->disk_path : '/'.ltrim($avatar->disk_path, '/'))
                    : null;
                $practice = $advocate->expertise->where('is_active', true)->pluck('subcategory.name')->filter()->unique()->take(2);
            @endphp
            <a class="listing-card advocate-tile" href="{{ route('website.lawyer', $advocate->id) }}">
                <div class="advocate-tile-top">
                    @if ($photo)
                        <img class="advocate-avatar" loading="lazy" width="50" height="50" alt="" src="{{ $photo }}">
                    @else
                        <span class="advocate-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($advocate->display_name, 0, 1)) }}</span>
                    @endif
                    <span class="advocate-status {{ $advocate->is_live ? 'is-live' : '' }}">{{ $advocate->is_live ? 'Online now' : 'Verified advocate' }}</span>
                </div>
                <h3>{{ $advocate->display_name }}</h3>
                @if ($practice->isNotEmpty())<p>{{ $practice->implode(' · ') }}</p>@endif
                <p>{{ collect([$advocate->courtDistrict?->name ?? $advocate->practiceCity?->name, $advocate->practiceState?->name ?? $advocate->courtDistrict?->state?->name, $advocate->experience_years ? $advocate->experience_years.' years of experience' : null])->filter()->implode(' · ') }}</p>
                <span class="text-link">View profile <span aria-hidden="true">↗</span></span>
            </a>
        @endforeach
    </div>
    @if ($advocates->count() > 1)
        <div class="carousel-controls" data-carousel-controls hidden>
            <button type="button" aria-label="Previous advocates" data-carousel-step="-1">←</button>
            <button type="button" aria-label="Next advocates" data-carousel-step="1">→</button>
        </div>
    @endif
@endif
