@extends('layouts.admin')
@section('title', 'Free question')
@section('content')
<a class="btn btn-light border mb-3" href="{{ route('admin.free-questions.index') }}">Back to free questions</a>
@if ($question->author_key)
    <a class="btn btn-light border mb-3" href="{{ route('admin.customers.show', $question->author_key) }}#account-status">View author or ban account</a>
@endif
<article class="admin-card p-4 mb-3">
    @include('admin.community.moderate', ['target' => $question, 'answerId' => 0])
    <h1 class="page-title h3">{{ $question->title }}</h1>
    <p class="text-muted small">{{ $question->author ?? 'Unknown' }} · {{ $question->category ?: 'General' }} · {{ \Illuminate\Support\Carbon::parse($question->created_at)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' }} @if($question->hidden_at) · Hidden @endif</p>
    <p class="mb-0 text-break" style="white-space: pre-wrap">{{ $question->body }}</p>
</article>
<section class="admin-card p-4">
    <h2 class="h5 mb-3">Answers ({{ $answers->total() }})</h2>
    @forelse ($answers as $answer)
        <article class="border-top py-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                @if($answer->lawyer_id)
                    <a href="{{ route('admin.lawyers.show', $answer->lawyer_id) }}">{{ $answer->author }}</a>
                @else
                    <strong>{{ $answer->author ?? 'Unknown' }}</strong>
                @endif
                <time class="text-muted small">{{ \Illuminate\Support\Carbon::parse($answer->created_at)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' }}</time>
            </div>
            @include('admin.community.moderate', ['target' => $answer, 'answerId' => $answer->id])
            <p class="mb-0 text-break"  style="white-space: pre-wrap">{{ $answer->body }}</p>
        </article>
    @empty
        <p class="text-muted mb-0">No answers yet.</p>
    @endforelse
    @include('admin.partials.pagination', ['paginator' => $answers])
</section>
@endsection
