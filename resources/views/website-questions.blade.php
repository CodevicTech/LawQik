@extends('layouts.website')

@section('title', ($question->title ?? 'Public legal questions').' | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> COMMUNITY ADVICE</p>
    <h1>{{ $question->title ?? ($mine ? 'My questions' : 'Public legal questions') }}</h1>
    @unless (isset($question))<p>{{ $mine ? 'See your questions and any advocate replies.' : 'Read questions and answers from the LawQik community.' }}</p>@endunless
    <div class="actions">
        <a class="button button-primary" href="{{ route('website.ask') }}">Ask a free question</a>
        @auth('customer-web')
            <a class="button button-light" href="{{ $mine ? route('website.questions') : route('website.questions', ['mine' => 1]) }}">{{ $mine ? 'Public questions' : 'My questions' }}</a>
        @endauth
        @isset($question)<a class="button button-light" href="{{ route('website.questions', ['mine' => $mine ? 1 : null]) }}">Back to questions</a>@endisset
    </div>
</div></section>
<div class="shell page-content">
    @isset($question)
        <div class="readable">
            <p class="tag">{{ $question->category }}</p>
            @if ($question->hidden_at ?? null)<p class="notice">This question is hidden from the public list.</p>@endif
            <p class="prose">{{ $question->body }}</p>
            <h2>Advocate answers</h2>
            @forelse ($answers as $answer)
                <article class="listing-card">
                    <h3>{{ $answer->advocate }}</h3>
                    @php($date = Illuminate\Support\Carbon::parse($answer->created_at)->timezone('Asia/Kolkata'))
                    <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('j M Y, g:i a') }} IST</time>
                    <p class="prose">{{ $answer->body }}</p>
                </article>
            @empty
                <p class="notice">This question is waiting for an answer.</p>
            @endforelse
            {{ $answers->links('website-pagination') }}
        </div>
    @else
        <form class="filter-form question-filter" method="get" action="{{ route('website.questions') }}">
            @if ($mine)<input type="hidden" name="mine" value="1">@endif
            <label class="field">Search questions<input type="search" name="q" maxlength="120" value="{{ $query }}" placeholder="Search a legal topic"></label>
            <button class="button button-primary">Search</button>
        </form>
        <div class="directory-grid result-summary">
            @forelse ($questions as $item)
                <a class="listing-card" href="{{ route('website.question', ['question' => $item->id, 'mine' => $mine ? 1 : null]) }}">
                    <span class="tag">{{ $item->category }}</span><h3>{{ $item->title }}</h3>
                    <p>{{ Illuminate\Support\Str::limit($item->body, 150) }}</p>
                    <span class="text-link">{{ $item->answer_count }} {{ Illuminate\Support\Str::plural('answer', $item->answer_count) }} ↗</span>
                </a>
            @empty
                <p class="notice">{{ $mine ? 'None of your questions match this search.' : 'No public questions match your search.' }}</p>
            @endforelse
        </div>
        {{ $questions->links('website-pagination') }}
    @endisset
</div>
@endsection
