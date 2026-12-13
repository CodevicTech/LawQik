@extends('layouts.admin')

@section('title', 'Edit customer')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Edit customer</h1>
        <p class="page-subtitle mb-0">{{ $customer->name }} · {{ $customer->email }}</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ route('admin.customers.update', $customer) }}">
            @csrf
            @method('PUT')
            @include('admin.customers.partials.form', ['customer' => $customer])
        </form>
    </div>
@endsection
