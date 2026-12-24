<div class="card p-3 mb-3">
<h3 class="h5">Direct booking prices</h3>
<p class="small text-muted">Lawyer rates apply when a client selects this lawyer. Other sessions use platform pricing.</p>
<div class="row g-2">
@foreach(['chat'=>'Chat','voice'=>'Audio','video'=>'Video'] as $code=>$title)
<div class="col-md-4"><div class="border rounded p-3"><strong>{{ $title }}</strong>
@foreach([15,30,45] as $duration)
@php($rate=collect($prices)->where('consultation_type_code',$code)->firstWhere('duration_minutes',$duration))
<div class="d-flex justify-content-between mt-2"><span>{{ $duration }} min</span><b>{{ $rate ? '₹'.number_format($rate['amount_minor']/100,2) : 'Platform rate' }}</b></div>
@endforeach
</div></div>
@endforeach
</div></div>
<div class="card mb-3 p-3">
<h3 class="h5">Service access</h3>
@foreach($services as [$title,$on,$eligible,$key])
<div class="d-flex gap-2 align-items-center border-top py-2">
<div class="me-auto">{{ $title }}
@if(!$eligible)<small class="d-block text-muted">Enabling adds the required practice area.</small>@endif</div>
<span class="badge {{ $on?'bg-success':'bg-secondary' }}">{{ $on?'On':(in_array($key,$lawyer->blocked_services??[],true)?'Admin disabled':'Off') }}</span>
@if(auth()->user()->hasRole('admin'))
<form method="post" action="{{ route('admin.lawyers.service',$lawyer) }}#services">@csrf
<input type="hidden" name="key" value="{{ $key }}">
<input type="hidden" name="enabled" value="{{ $on?0:1 }}">
<button class="btn btn-sm {{ $on?'btn-outline-danger':'btn-outline-success' }}" data-confirm="{{ $on?'Disable':'Enable' }} {{ $title }} for this lawyer?">{{ $on?'Disable':'Enable' }}</button>
</form>
@endif
</div>
@endforeach
</div>
@if(auth()->user()->hasRole('admin'))
<section class="card p-3 mb-3" id="payouts">
<h3 class="h5">Bank accounts and UPI history</h3>
<p class="text-muted small">Changes require approval. Viewing full details is logged. Times are in IST.</p>
@forelse($accounts as $row)
<div class="border-top py-3" id="payout-{{ $row->id }}">
<div class="d-flex align-items-center gap-2 flex-wrap"><b>#{{ $row->id }} · {{ strtoupper($row->type) }} · {{ $row->holder_name }}</b>
<span class="badge {{ $row->trashed()?'bg-secondary':($row->is_verified?'bg-success':'bg-danger') }}">{{ $row->review_status ?? ($row->trashed()?'Removed':($row->is_verified?'Approved':'Pending')) }}</span>
@if($row->is_default) Default @endif
@if($row->replaces_id) Replaces #{{ $row->replaces_id }} @endif
<form class="ms-auto" method="post" target="_blank" rel="noopener" action="{{ route('admin.lawyers.reveal',[$lawyer,$row->id]) }}">@csrf<button class="btn btn-sm btn-outline-navy">View full details ↗</button></form>
</div>
<div>{{ $row->bank_name }} {{ $row->ifsc }}</div>
<small>Added {{ $ist($row->created_at) }} @if($row->reviewed_at) · Reviewed {{ $ist($row->reviewed_at) }} by #{{ $row->reviewed_by }} @endif @if($row->trashed()) · Archived {{ $ist($row->deleted_at) }} @endif {{ $row->review_reason }}</small>
@if(!$row->trashed() && !$row->is_verified)
<form action="{{ route('admin.lawyers.payout',[$lawyer,$row]) }}#payouts" method="post" class="d-flex flex-wrap gap-2 mt-2">@csrf
<input class="form-control" name="reason" maxlength="500" placeholder="Reason required for rejection" aria-label="Decision reason">
<button class="btn btn-success" name="decision" value="approve" data-confirm="Approve these payout details after checking the beneficiary?">Approve</button>
<button class="btn btn-outline-danger" name="decision" value="reject">Reject</button>
</form>
@endif
</div>
@empty<p>No payout accounts submitted.</p>@endforelse
</section>
@endif
