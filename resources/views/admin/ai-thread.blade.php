@extends('layouts.admin')
@section('title','AI conversation')
@section('content')
<a href="{{ route('admin.agent.index') }}#history">← AI Management</a>
<section class="admin-card p-4 mt-3">
<h1 class="h4">Private AI conversation</h1>
@if($thread->user)<a href="{{ route('admin.customers.show',$thread->user) }}">{{ $thread->user->name }}</a>@endif
<div class="text-muted mb-3">{{ $thread->public_id }} · {{ $thread->status }}</div>
@foreach($thread->messages as $message)
<article class="border rounded p-3 mb-3 {{ $message->role==='user'?'ms-md-5 bg-light':'me-md-5' }}">
<b>{{ $message->role==='user'?'Customer':'AI assistant' }}</b>
<small class="text-muted">{{ $message->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST · {{ $message->metadata['status']??'' }}</small>
<div class="text-break mt-2" style="white-space:pre-wrap">{{ $message->body }}</div></article>
@endforeach
</section>
@endsection
