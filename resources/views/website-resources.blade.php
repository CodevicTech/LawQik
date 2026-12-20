@extends('layouts.website')

@php
    [$resourceHeading, $resourceIntro] = match ($section ?? '') {
        'news' => ['Legal news and updates', 'Browse published LawQik updates about courts, legislation, and legal services.'],
        'codes' => ['BNS / BNSS / BSA', 'Browse published material on India’s criminal law, procedure and evidence codes.'],
        'judgments' => ['Landmark judgments', 'Explore published case summaries. Keep the court, decision date, and case name handy when you discuss a judgment.'],
        'learning' => ['Legal guides', 'Find explanations and resources to help you prepare for a legal conversation.'],
        default => ['Legal resources', 'Explore legal updates, published judgment summaries, and guides.'],
    };
@endphp
@section('title', ($article->title ?? $resourceHeading).' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> LAWQIK RESOURCES</p>
    <h1>{{ $article->title ?? $resourceHeading }}</h1>
    @if (! isset($article))<p>{{ $resourceIntro }}</p>@endif
</div></section>
<div class="shell page-content">
    @isset($article)
        <article class="readable">
            <p class="prose" @if ($article->section === 'codes') style="white-space: pre-line" @endif>{{ $article->body }}</p>
            @if ($article->section === 'codes')
                <a class="button button-light" href="{{ route('website.service', ['service' => 'ai', 'explain' => $article->title]) }}">Explain this section with AI</a>
            @endif
            <a class="text-link" href="{{ route('website.resources') }}">← Back to legal resources</a>
        </article>
    @else
        <div class="chips result-summary" aria-label="Resource sections">
            @foreach (['' => 'All', 'news' => 'News', 'codes' => 'BNS / BNSS / BSA', 'judgments' => 'Landmark judgments', 'learning' => 'Legal guides'] as $key => $tab)
                <a href="{{ route('website.resources', $key === '' ? [] : ['section' => $key]) }}" @if ($section === $key) aria-current="page" @endif>{{ $tab }}</a>
            @endforeach
        </div>
        @if ($section === 'codes')
            <form method="GET" action="{{ route('website.resources') }}" class="result-summary">
                <input type="hidden" name="section" value="codes">
                <label class="field">Search by section number or keyword
                    <input type="search" name="q" value="{{ $search }}" placeholder="e.g. BNS 303" maxlength="200">
                </label>
                <button type="submit" class="button">Search sections</button>
            </form>
        @endif
        @if ($searchRequired)
            <p>Enter a section number or keyword to find a provision.</p>
        @elseif ($articles === null)
            <p class="notice">Legal resources are temporarily unavailable. Please try again shortly.</p>
        @elseif ($articles->isEmpty() && $section === 'codes')
            <p>No sections matched your search.</p>
        @elseif ($articles->isEmpty())
            <section class="readable">
                <h2>Explore related help</h2>
                <p>There are no published articles in this section yet.</p>
                <div class="actions">
                    <a class="button button-light" href="{{ route('website.questions') }}">Browse public Q&amp;A</a>
                    <a class="button button-light" href="{{ route('website.lawyers') }}">Find an advocate</a>
                </div>
            </section>
        @else
            <div class="directory-grid">
                @foreach ($articles as $story)
                    <a class="listing-card" href="{{ route('website.article', ['article' => $story->id]) }}">
                        <h3>{{ $story->title }}</h3><p>{{ \Illuminate\Support\Str::limit(strip_tags($story->body ?? ''), 145) }}</p>
                        <span class="text-link">{{ $section === 'codes' ? 'Read section' : 'Read article' }} <span aria-hidden="true">↗</span></span>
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
 
