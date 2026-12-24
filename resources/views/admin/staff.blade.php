@extends('layouts.admin')
@section('title','My workspace')
@section('content')
<h1 class="page-title h3">My workspace</h1>
<p>Open an area assigned to your role.</p>
<div class="admin-card p-4 d-grid gap-3">@include('admin.partials.staff')</div>
@endsection
