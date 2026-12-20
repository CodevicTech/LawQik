@extends('layouts.website')

@section('title', 'Search | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <h1>Search LawQik</h1>
</div></section>
<div class="shell page-content">
    <form class="search-form readable" method="get" action="{{ route('website.search') }}">
        <label class="sr-only" for="site-query">Search lawyers, questions, news, or services</label>
        <div class="search-input"><span class="search-icon" aria-hidden="true"></span><input type="search" id="site-query" name="q" maxlength="120" value="{{ $query }}" placeholder="Lawyer, question, news, or service" required></div>
        <button class="button button-primary" type="submit">Search</button>
    </form>
    @if ($query !== '')
        @if ($results->isEmpty())
            <p class="notice result-summary">No matching results.</p>
        @else
            <div class="directory-grid result-summary">
                @foreach ($results as [$title, $type, $href])
                    <a class="listing-card" href="{{ $href }}"><span class="tag">{{ $type }}</span><h3>{{ $title }}</h3></a>
                @endforeach
            </div>
        @endif
    @endif
</div>
@endsection
