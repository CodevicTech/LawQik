@extends('layouts.website')

@section('title', ($article->title ?? 'Legal resources').' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> LAWQIK RESOURCES</p>
    <h1>{{ $article->title ?? 'Legal resources' }}</h1>
    @if (! isset($article))<p>Read updates and guides published by LawQik.</p>@endif
</div></section>
<div class="shell page-content">
    @isset($article)
        <article class="readable">
            <p class="prose">{{ $article->body }}</p>
            <a class="text-link" href="{{ route('website.resources') }}">← Back to legal resources</a>
        </article>
    @else
        <div class="chips result-summary" aria-label="Resource sections">
            @foreach (['' => 'All', 'news' => 'News', 'codes' => 'BNS / BNSS / BSA', 'judgments' => 'Landmark judgments', 'learning' => 'Legal guides'] as $key => $tab)
                <a href="{{ route('website.resources', $key === '' ? [] : ['section' => $key]) }}" @if ($section === $key) aria-current="page" @endif>{{ $tab }}</a>
            @endforeach
        </div>
        @if ($articles === null)
            <p class="notice">Legal resources are temporarily unavailable. Please try again shortly.</p>
        @elseif ($articles->isEmpty())
            <p class="notice">There are no published articles yet.</p>
        @else
            <div class="directory-grid">
                @foreach ($articles as $story)
                    <a class="listing-card" href="{{ route('website.article', ['article' => $story->id]) }}">
                        <h3>{{ $story->title }}</h3><p>{{ \Illuminate\Support\Str::limit(strip_tags($story->body ?? ''), 145) }}</p>
                        <span class="text-link">Read article <span aria-hidden="true">↗</span></span>
                    </a>
                @endforeach
            </div>
        @endif
        @if ($articles?->hasPages())
            <nav class="pagination-simple" aria-label="Article pages">
                @if ($articles->previousPageUrl())<a class="button button-light" href="{{ $articles->previousPageUrl() }}">← Previous</a>@endif
                @if ($articles->nextPageUrl())<a class="button button-light" href="{{ $articles->nextPageUrl() }}">Next →</a>@endif
            </nav>
        @endif
    @endisset
</div>
@endsection
 
