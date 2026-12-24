@extends('layouts.admin')
@section('title','AI Management')
@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
<div><h1 class="page-title h3">AI Management</h1><div class="text-muted">Legal assistant · Website and client app</div></div>
<span class="badge {{ !$agent['enabled']?'bg-secondary':($ready?'bg-success':'bg-warning text-dark') }} p-2">{{ !$agent['enabled']?'Paused':($ready?'OpenAI configured':'OpenAI setup required') }}</span>
</div>
<div class="d-flex flex-wrap gap-2 mb-3">
<a class="btn btn-outline-navy" href="#agent">Agent settings</a><a class="btn btn-outline-navy" href="#library">Knowledge library</a><a class="btn btn-outline-navy" href="#history">Conversation history</a>
<a class="btn btn-outline-navy" href="{{ route('admin.ai-credits.index') }}">Credit pricing ↗</a>
<a class="btn btn-outline-navy" href="{{ route('admin.ai-credits.usage') }}">Usage log ↗</a>
</div>
@php($input=$usage->sum('input_count'))
@php($output=$usage->sum('output_count'))
@php($counts=$usage->pluck('total','status'))
<div class="row g-2 mb-2">
@foreach(['Answered'=>$counts['success']??0,'Refused'=>$counts['refused']??0,'Failed'=>$counts['failed']??0,'Tokens'=>number_format($input+$output),'Est. token cost'=>($agent['input_rate']||$agent['output_rate'])?'₹'.number_format(($input*$agent['input_rate']+$output*$agent['output_rate'])/1000000,2):'Set rates'] as $label=>$value)
<div class="col-6 col-xl"><div class="admin-card h-100 p-3"><small class="text-muted">{{ $label }}</small><div class="h4 mt-1 mb-0">{{ $value }}</div></div></div>
@endforeach
</div>
<p class="small text-muted">{{ now('Asia/Kolkata')->format('F Y') }} · IST · Customer questions only. Estimates use current rates and exclude storage, file search and admin tests.</p>
<div class="row g-3">
<div class="col-xl-7">
<form class="admin-card p-4" id="agent" action="{{ route('admin.agent.update') }}" method="post">@csrf @method('PUT')
<div class="d-flex justify-content-between align-items-center"><h2 class="h5">Agent settings</h2>
<label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" @checked($agent['enabled'])> Enable assistant</label></div>
<div class="row g-3 mt-1">
<label class="col-md-6">Agent name<input class="form-control" name="name" required maxlength="70" value="{{ $agent['name'] }}"></label>
<label class="col-md-6">Tone<input class="form-control" name="tone" required maxlength="120" value="{{ $agent['tone'] }}"></label>
<label class="col-12">OpenAI API key<input class="form-control" name="password" type="password" autocomplete="new-password" placeholder="{{ filled(config('ai.api_key'))?'Saved · Leave blank to keep':'Paste your project key' }}"></label>
<label class="col-md-7">OpenAI model<input name="model" required class="form-control" value="{{ config('ai.model') ?: 'gpt-4o-mini' }}"></label>
<label class="col-md-5">Max output tokens<input type="number" min="256" max="4096" required name="max_tokens" class="form-control" value="{{ $agent['max_tokens'] }}"></label>
<div class="small text-muted">Saving selects OpenAI at api.openai.com/v1. The key and model also apply to AI drafting and document analysis. Use a model supporting structured responses.</div>
<label class="col-12">Agent instructions<textarea name="instructions" maxlength="6000" class="form-control" rows="6" required>{{ $agent['instructions'] }}</textarea></label>
<div class="col-12"><strong>Legal questions only</strong> · Always enforced
<p class="small text-muted mb-1">The assistant identifies itself as AI. Refusals do not use customer credits.</p>
<label><input type="checkbox" name="strict" value="1" @checked($agent['strict'])> Also require recognized legal terms before sending to OpenAI</label>
<div class="small text-muted">This extra filter can reject plain-language questions.</div></div>
<div class="col-12">Response languages
@foreach(['en'=>'English','hi'=>'Hindi'] as $key=>$label)
<label class="ms-2"><input type="checkbox" name="languages[]" value="{{ $key }}" @checked(in_array($key,$agent['languages']))> {{ $label }}</label>
@endforeach
</div>
@foreach(['free_questions'=>'Free questions per user','daily_question_limit'=>'Daily answer limit','followup_limit'=>'Follow-ups per thread'] as $key=>$label)
<label class="col-md-4">{{ $label }}<input type="number" required class="form-control" name="{{ $key }}" min="{{ $key==='followup_limit'?2:($key==='free_questions'?0:1) }}" max="{{ $key==='followup_limit'?3:($key==='free_questions'?10000:1000) }}" value="{{ $limits[$key] }}"></label>
@endforeach
<div class="small text-muted">One successful answer uses one free question or one credit. Follow-up limits apply to new threads.</div>
@foreach(['input_rate'=>'Input','output_rate'=>'Output'] as $key=>$label)
<label class="col-md-6">{{ $label }} ₹ per million tokens<input type="number" class="form-control" name="{{ $key }}" required min="0" step="0.01" value="{{ $agent[$key] }}"></label>
@endforeach
</div><button class="btn btn-gold mt-4">Save AI settings</button>
</form>
</div>
<div class="col-xl-5">
<section class="admin-card p-4 mb-3"><h2 class="h5">Test saved agent</h2>
<p class="small text-muted">Uses your OpenAI account without charging a customer. Use a fictional question.</p>
<form action="{{ route('admin.agent.test') }}" method="post">@csrf
<textarea class="form-control mb-2" name="question" aria-label="Test question" rows="3" maxlength="1200" required>My landlord has withheld my rent deposit. What records should I gather?</textarea>
<button class="btn btn-outline-navy" @disabled(!$ready)>Run test</button></form>
@if(session('agent_test'))<div class="border-top mt-3 pt-3 text-break" style="white-space:pre-wrap">{{ session('agent_test') }}</div>@endif
</section>
<section class="admin-card p-4" id="library"><h2 class="h5">Knowledge library</h2>
<p class="small text-muted">Upload verified public legal references for OpenAI file search. These PDFs go to your OpenAI project and may incur storage costs. Never upload client files here.</p>
<form action="{{ route('admin.agent.upload') }}" method="post" enctype="multipart/form-data">@csrf
<input class="form-control mb-2" type="file" name="pdf" accept="application/pdf" aria-label="Reference PDF" required>
<label class="small mb-2"><input type="checkbox" name="public_reference" required> This is a public reference I can share with OpenAI.</label>
<button class="btn btn-gold" @disabled(!$ready)>Upload PDF · 10 MB max</button></form>
@if($library['store'])
<form class="mt-3" action="{{ route('admin.agent.refresh') }}" method="post">@csrf<button class="btn btn-outline-navy btn-sm">Refresh indexing status</button></form>
@endif
@forelse($library['files'] as $id=>$file)
<div class="border-top mt-3 pt-3 text-break"><strong>{{ $file['name'] }}</strong>
<div class="small">{{ $file['status'] }} · {{ $file['added'] }} IST</div>
<form method="post" action="{{ route('admin.agent.remove',$id) }}">@csrf @method('DELETE')
<button class="btn btn-sm btn-outline-danger mt-2" data-confirm="Delete this reference from OpenAI and remove it from the assistant?">Delete file</button></form></div>
@empty<p class="small text-muted mt-3">No reference PDFs uploaded.</p>@endforelse
</section></div></div>
<section id="history" class="admin-card p-4 mt-3">
<h2 class="h5">Conversation history</h2><p class="small text-muted">Opening a private conversation is logged. Times are in IST.</p>
<form class="d-flex gap-2 mb-3" action="{{ route('admin.agent.index') }}#history"><input class="form-control" name="search" placeholder="Customer name or email" value="{{ request('search') }}"><button class="btn btn-outline-navy">Search</button></form>
@forelse($threads as $thread)
<div class="d-flex flex-wrap gap-3 border-top align-items-center py-3"><b class="me-auto">{{ $thread->user?->name ?? 'Former customer' }}</b><small>{{ $thread->updated_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} · {{ $thread->message_count }} questions · {{ $thread->status }}</small>
<a href="{{ route('admin.agent.history',$thread) }}">View thread ↗</a></div>
@empty<p>No matching conversations.</p>@endforelse
{{ $threads->links() }}</section>
@endsection
