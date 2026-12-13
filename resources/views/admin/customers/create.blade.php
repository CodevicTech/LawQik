@extends('layouts.admin')

@section('title', 'Add customer')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Add customer</h1>
        <p class="page-subtitle mb-0">Create a customer account with an initial profile.</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ route('admin.customers.store') }}">
            @csrf
            @include('admin.customers.partials.form', ['customer' => null])
        </form>
    </div>
@endsection
