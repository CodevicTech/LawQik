@extends('layouts.admin')
@section('title', 'Add lawyer')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="page-title h3 mb-0">Add lawyer</h1>
    <a class="btn btn-light border" href="{{ route('admin.lawyers.index') }}">Back to lawyers</a>
</div>
<form method="post" action="{{ route('admin.lawyers.store') }}" class="admin-card p-4">
    @csrf
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="display_name">Full name</label><input class="form-control" id="display_name" name="display_name" maxlength="150" value="{{ old('display_name') }}" required></div>
        <div class="col-md-6"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required></div>
        <div class="col-md-6"><label class="form-label" for="password">Initial password</label><input class="form-control" id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
        <div class="col-md-6"><label class="form-label" for="password_confirmation">Confirm password</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></div>
        <div class="col-md-6"><label class="form-label" for="bar_registration_number">Bar registration number</label><input class="form-control" id="bar_registration_number" name="bar_registration_number" maxlength="100" value="{{ old('bar_registration_number') }}"></div>
        <div class="col-md-6"><label class="form-label" for="experience_years">Years of experience</label><input class="form-control" id="experience_years" name="experience_years" type="number" min="0" max="80" value="{{ old('experience_years') }}"></div>
        <div class="col-md-6"><label class="form-label" for="subcategory_id">Primary expertise</label><select class="form-select" id="subcategory_id" name="subcategory_id"><option value="">Select expertise</option>@foreach ($expertise as $item)<option value="{{ $item->id }}" @selected((int) old('subcategory_id') === $item->id)>{{ $item->name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="bio">About</label><textarea class="form-control" id="bio" name="bio" rows="4" maxlength="5000">{{ old('bio') }}</textarea></div>
    </div>
    <p class="text-muted small my-3">The lawyer can sign in after you share the initial password privately. The profile appears in the directory after verification.</p>
    <button class="btn btn-gold">Add lawyer</button>
</form>
@endsection
