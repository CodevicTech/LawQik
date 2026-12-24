@extends('layouts.admin')
@section('title','Payout approvals')
@section('content')
<h1 class="h3">Payout approvals</h1><div class="card p-3">
@forelse($accounts as $row)
<div class="border-bottom py-3">
<a href="{{ route('admin.lawyers.show',$row->lawyer_profile_id) }}#payout-{{ $row->id }}">{{ $row->lawyerProfile?->display_name }} · {{ strtoupper($row->type) }} #{{ $row->id }} · {{ $row->replaces_id?'Replacement':'New account' }}</a>
<small>{{ $row->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST</small></div>
@empty No payout details awaiting review. @endforelse
{{ $accounts->links() }}</div>
@endsection