@extends('layouts.admin')
@section('title', 'Free questions')
@section('content')
<h1 class="page-title h3 mb-3">Free questions</h1>
<div class="admin-card">
    <form method="get" class="admin-filter-bar">
        <div><label class="form-label" for="q">Search questions</label><input class="form-control" id="q" name="q" value="{{ $search }}" placeholder="Question or client name"></div>
        <div class="align-self-end"><button class="btn btn-outline-navy">Search</button></div>
    </form>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>Question</th><th>Client</th><th>Category</th><th>Status</th><th>Posted</th></tr></thead>
            <tbody>
            @forelse ($questions as $question)
                <tr>
                    <td><a href="{{ route('admin.free-questions.show', $question->id) }}">{{ $question->title }}</a></td>
                    <td>{{ $question->author ?? 'Unknown' }}</td>
                    <td>{{ $question->category ?: 'General' }}</td>
                    <td>{{ $question->answer_count }} {{ Str::plural('answer', $question->answer_count) }} @if($question->hidden_at)<small class="text-muted">· Hidden</small>@endif</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($question->created_at)->format('d M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="admin-empty">No questions found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['paginator' => $questions])
</div>
@endsection
