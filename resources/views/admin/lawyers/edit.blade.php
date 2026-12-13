@extends('layouts.admin')

@section('title', 'Edit lawyer')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Edit lawyer</h1>
        <p class="page-subtitle mb-0">{{ $lawyer->display_name }} · {{ $lawyer->user?->email }}</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ route('admin.lawyers.update', $lawyer) }}">
            @csrf
            @method('PUT')
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="display_name">Display name</label>
                    <input class="form-control" id="display_name" name="display_name" value="{{ old('display_name', $lawyer->display_name) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="bar_registration_number">Bar registration number</label>
                    <input class="form-control" id="bar_registration_number" name="bar_registration_number" value="{{ old('bar_registration_number', $lawyer->bar_registration_number) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="bar_council">Bar council</label>
                    <input class="form-control" id="bar_council" name="bar_council" value="{{ old('bar_council', $lawyer->bar_council) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="enrollment_year">Enrollment year</label>
                    <input class="form-control" type="number" id="enrollment_year" name="enrollment_year" value="{{ old('enrollment_year', $lawyer->enrollment_year) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="experience_years">Experience (years)</label>
                    <input class="form-control" type="number" id="experience_years" name="experience_years" value="{{ old('experience_years', $lawyer->experience_years) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="practice_state_id">Practice state</label>
                    <select class="form-select" id="practice_state_id" name="practice_state_id">
                        <option value="">—</option>
                        @foreach ($states as $state)
                            <option value="{{ $state->id }}" @selected((string) old('practice_state_id', $lawyer->practice_state_id) === (string) $state->id)>{{ $state->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="practice_city_id">Practice city</label>
                    <select class="form-select" id="practice_city_id" name="practice_city_id">
                        <option value="">—</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city->id }}" @selected((string) old('practice_city_id', $lawyer->practice_city_id) === (string) $city->id)>{{ $city->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="bio">Bio</label>
                    <textarea class="form-control" id="bio" name="bio" rows="5">{{ old('bio', $lawyer->bio) }}</textarea>
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="accepts_instant" name="accepts_instant" value="1" @checked(old('accepts_instant', $lawyer->accepts_instant))>
                        <label class="form-check-label" for="accepts_instant">Accept instant consultations</label>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">Save changes</button>
                <a href="{{ route('admin.lawyers.show', $lawyer) }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
