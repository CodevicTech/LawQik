@extends('layouts.admin')
@section('title', 'Legal publications')
@section('content')
<h1 class="page-title h3">Legal publications</h1>
<form class="admin-card p-4 mb-4" method="post" enctype="multipart/form-data" action="{{ route('admin.publications.store') }}">
    @csrf
    @foreach ($errors->all() as $error)<p class="text-danger">{{ $error }}</p>@endforeach
    <label for="section" class="form-label">Publish to</label>
    <select class="form-select mb-3" id="section" name="section">
        @foreach (['news'=>'Legal news & updates','codes'=>'BNS / BNSS / BSA','judgments'=>'Court judgments','learning'=>'Legal learning & awareness'] as $key=>$label)
        <option value="{{ $key }}" @selected(old('section') === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <label for="category" class="form-label">News category</label>
    <select id="category" name="category" class="form-select mb-3">
        @foreach (\App\Http\Controllers\Api\V1\CommunityController::NEWS_CATEGORIES as $value => $label)
            <option value="{{ $value }}" @selected(old('category', 'general') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <label for="cover_image" class="form-label">Upload news cover (optional)</label>
    <input class="form-control mb-3" id="cover_image" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp">
    <label for="cover_url" class="form-label">News cover image URL (optional)</label>
    <input class="form-control mb-3" id="cover_url" name="cover_url" type="url" value="{{ old('cover_url') }}" placeholder="https://">
    <label for="title" class="form-label">Headline</label>
    <input class="form-control mb-3" id="title" name="title" maxlength="200" required value="{{ old('title') }}">
    <p class="text-muted">For codes, publish one provision per entry. Include the act, section number and heading in the title, and paste the official text and source URL into the article. Readers can search both fields.</p>
    <label for="body" class="form-label">Article</label>
    <textarea class="form-control mb-3" id="body" name="body" rows="8" required maxlength="20000" data-story="[]">{{ old('body') }}</textarea>
    <button class="btn btn-gold">Publish</button>
</form>
<form class="admin-card p-4 mb-4" method="post" enctype="multipart/form-data" action="{{ route('admin.publications.import') }}">
    @csrf
    <h2 class="h5">Import provisions from PDF</h2>
    <p>Use a searchable copy of the act. Imported provisions stay hidden until reviewed.</p>
    <label for="act" class="form-label">Act</label>
    <select id="act" name="act" class="form-select mb-3"><option>BNS</option><option>BNSS</option><option>BSA</option></select>
    <label for="pdf" class="form-label">PDF file</label>
    <input id="pdf" name="pdf" class="form-control mb-3" type="file" accept="application/pdf" required>
    <label for="sections" class="form-label">Section numbers (optional)</label>
    <input id="sections" name="sections" class="form-control mb-3" maxlength="300" placeholder="For example, 3, 35, 103. Leave blank for all.">
    <button class="btn btn-primary">Import as drafts</button>
</form>
<form method="post" class="mb-3" action="{{ route('admin.publications.demo') }}">
    @csrf
    <button class="btn btn-outline-primary">Add demo questions, news and judgment</button>
</form>
@forelse ($posts as $post)
<article class="admin-card p-3 mb-2"><small>{{ ucfirst($post->section) }} · {{ $post->hidden_at ? 'Hidden' : 'Visible' }} · {{ $post->created_at }}</small><h2 class="h5">{{ $post->title }}</h2><p style="white-space:pre-line">{{ $post->body }}</p>
    <details class="mb-2">
        <summary>Edit post</summary>
        <form method="post" enctype="multipart/form-data" action="{{ route('admin.publications.update', $post->id) }}">
            @csrf
            @method('PUT')
            <label class="form-label" for="title-{{ $post->id }}">Title</label>
            <input class="form-control mb-2" id="title-{{ $post->id }}" name="title" maxlength="200" required value="{{ $post->title }}">
            <label class="form-label" for="body-{{ $post->id }}">Body</label>
            <textarea class="form-control mb-2" id="body-{{ $post->id }}" name="body" rows="5" required @if ($post->section === 'news') data-story="{{ $post->news_content ?? '[]' }}" @endif>{{ $post->body }}</textarea>
            @if ($post->section === 'news')
                <label for="category-{{ $post->id }}" class="form-label">News category</label>
                <select id="category-{{ $post->id }}" name="category" class="form-select mb-2">
                    @foreach (\App\Http\Controllers\Api\V1\CommunityController::NEWS_CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected($post->category === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="form-label" for="upload-{{ $post->id }}">Replace cover image</label>
                <input class="form-control mb-2" id="upload-{{ $post->id }}" name="cover_image" type="file" accept="image/jpeg,image/png,image/webp">
                <label class="form-label" for="cover-{{ $post->id }}">Cover image URL (optional)</label>
                <input class="form-control mb-2" id="cover-{{ $post->id }}" name="cover_url" type="url" value="{{ $post->cover_url }}">
            @endif
            <button class="btn btn-primary">Save changes</button>
        </form>
    </details>
    <form method="post" action="{{ route('admin.publications.visibility', $post->id) }}">
        @csrf
        <input type="hidden" name="visible" value="{{ $post->hidden_at ? 1 : 0 }}">
        <button class="btn btn-outline-secondary">{{ $post->hidden_at ? 'Publish to app' : 'Hide from app' }}</button>
    </form>
</article>
@empty <p>No publications yet.</p> @endforelse
{{ $posts->links() }}
<template id="story-tools">
    <div class="mb-3">
        <div class="d-flex flex-wrap gap-1 mb-2">
            <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" data-format="bold">Bold</button>
            <button type="button" class="btn btn-sm btn-outline-secondary fst-italic" data-format="italic">Italic</button>
            <button type="button" class="btn btn-sm btn-outline-secondary text-decoration-underline" data-format="underline">Underline</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-format="removeFormat">Clear formatting</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-insert>Insert images</button>
            <input hidden type="file" multiple accept="image/jpeg,image/png,image/webp">
        </div>
        <div class="form-control" role="textbox" aria-label="News article" aria-multiline="true" contenteditable="true" style="white-space:pre-wrap;min-height:12rem;max-height:32rem;overflow:auto"></div>
        <small class="text-muted">Insert up to 10 images at the cursor. Use Backspace to remove an image. Keep each under 2 MB and all uploads together under 8 MB.</small>
        <div role="alert" class="text-danger"></div>
    </div>
</template>
@push('scripts')
<script data-admin-page src="/js/news-editor.js" defer></script>
@endpush
@endsection
