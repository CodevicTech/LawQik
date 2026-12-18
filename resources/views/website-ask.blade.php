@extends('layouts.website')

@section('title', 'Ask a free legal question | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <p class="eyebrow"><span></span> COMMUNITY ADVICE</p>
    <h1>Ask a free legal question</h1>
    <p>Post a question for advocates in the LawQik community.</p>
</div></section>
<div class="shell page-content"><div class="readable">
    @if (session('question_posted'))
        <p class="notice" role="status">Your question was posted. Check Community Advice in the LawQik app for responses.</p>
    @endif
    @if ($errors->any())
        <div class="notice notice-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @if ($customer)
        <p>Anyone can read your question on the public website. Leave out identifying details, contact information, and private documents.</p>
        <form class="stack-form" method="post" action="{{ route('website.ask.store') }}">
            @csrf
            <label class="field">Question title<input name="title" value="{{ old('title') }}" maxlength="200" required></label>
            <label class="field">Topic<select name="category">@foreach ($categories as $category)<option @selected(old('category', 'Other') === $category)>{{ $category }}</option>@endforeach</select></label>
            <label class="field">What would you like to ask?<textarea name="body" maxlength="5000" rows="6" required>{{ old('body') }}</textarea></label>
            <div><button class="button button-primary">Post question <span aria-hidden="true">↗</span></button></div>
        </form>
        <form method="post" action="{{ route('website.sign-out') }}">@csrf<button class="button button-light">Sign out</button></form>
    @else
        <h3>Sign in to LawQik</h3>
        <form class="stack-form" method="post" action="{{ route('website.sign-in') }}">
            @csrf
            <input type="hidden" name="next" value="{{ old('next', $next) }}">
            @if ($lawyer)<input type="hidden" name="lawyer" value="{{ $lawyer }}">@endif
            <label class="field">Username, email or mobile<input name="identity" value="{{ old('identity') }}" autocomplete="username" maxlength="254" required></label>
            <label class="field">Password<input type="password" name="password" autocomplete="current-password" required></label>
            <div><button class="button button-primary">Sign in <span aria-hidden="true">→</span></button></div>
        </form>
        <p>New to LawQik? <a class="text-link" href="{{ route('website.app', ['service' => 'account']) }}">Create an account in the app</a>.</p>
    @endif
</div></div>
@endsection
 
