@extends('layouts.website')

@section('title', ($question->title ?? 'Public legal questions').' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> COMMUNITY ADVICE</p>
    <h1>{{ $question->title ?? 'Public legal questions' }}</h1>
    @unless (isset($question))<p>Read questions and answers from the LawQik community.</p>@endunless
    <div class="actions">
        <a class="button button-primary" href="{{ route('website.ask') }}">Ask a free question</a>
        @isset($question)<a class="button button-light" href="{{ route('website.questions') }}">All questions</a>@endisset
    </div>
</div></section>
<div class="shell page-content">
    @isset($question)
        <div class="readable">
            <p class="tag">{{ $question->category }}</p>
            <p class="prose">{{ $question->body }}</p>
            <h2>Advocate answers</h2>
            @forelse ($answers as $answer)
                <article class="listing-card"><h3>{{ $answer->advocate }}</h3><p class="prose">{{ $answer->body }}</p></article>
            @empty
                <p class="notice">This question is waiting for an answer.</p>
            @endforelse
            {{ $answers->links('website-pagination') }}
        </div>
    @else
        <form class="filter-form question-filter" method="get" action="{{ route('website.questions') }}">
            <label class="field">Search questions<input type="search" name="q" maxlength="120" value="{{ $query }}" placeholder="Search a legal topic"></label>
            <button class="button button-primary">Search</button>
        </form>
        <div class="directory-grid result-summary">
            @forelse ($questions as $item)
                <a class="listing-card" href="{{ route('website.question', $item->id) }}">
                    <span class="tag">{{ $item->category }}</span><h3>{{ $item->title }}</h3>
                    <p>{{ Illuminate\Support\Str::limit($item->body, 150) }}</p>
                    <span class="text-link">{{ $item->answer_count }} {{ Illuminate\Support\Str::plural('answer', $item->answer_count) }} ↗</span>
                </a>
            @empty
                <p class="notice">No public questions match your search.</p>
            @endforelse
        </div>
        {{ $questions->links('website-pagination') }}
    @endisset
</div>
@endsection
