@php
    $profile = $customer?->customerProfile;
    $isCreate = $customer === null;
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="name">Full name</label>
        <input class="form-control" id="name" name="name" value="{{ old('name', $customer?->name) }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="email">Email</label>
        <input class="form-control" type="email" id="email" name="email" value="{{ old('email', $customer?->email) }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="phone_e164">Phone (E.164)</label>
        <input class="form-control" id="phone_e164" name="phone_e164" value="{{ old('phone_e164', $customer?->phone_e164) }}" placeholder="+919876543210">
    </div>
    <div class="col-md-6">
        <label class="form-label" for="preferred_language">Preferred language</label>
        <input class="form-control" id="preferred_language" name="preferred_language" value="{{ old('preferred_language', $customer?->preferred_language ?? 'en') }}" maxlength="2">
    </div>
    <div class="col-md-6">
        <label class="form-label" for="password">{{ $isCreate ? 'Password' : 'New password (optional)' }}</label>
        <input class="form-control" type="password" id="password" name="password" @required($isCreate)>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="password_confirmation">Confirm password</label>
        <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" @required($isCreate)>
    </div>
    @if ($isCreate)
        <div class="col-md-6">
            <label class="form-label" for="status">Account status</label>
            <select class="form-select" id="status" name="status">
                @foreach (['active', 'pending', 'suspended', 'banned'] as $option)
                    <option value="{{ $option }}" @selected(old('status', 'active') === $option)>{{ ucfirst($option) }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-md-6">
        <label class="form-label" for="timezone">Timezone</label>
        <input class="form-control" id="timezone" name="timezone" value="{{ old('timezone', $customer?->timezone ?? 'UTC') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="date_of_birth">Date of birth</label>
        <input class="form-control" type="date" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth', $profile?->date_of_birth?->format('Y-m-d')) }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="gender">Gender</label>
        <select class="form-select" id="gender" name="gender">
            <option value="">Not specified</option>
            @foreach (['male', 'female', 'other'] as $option)
                <option value="{{ $option }}" @selected(old('gender', $profile?->gender) === $option)>{{ ucfirst($option) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="preferred_state_id">Preferred state</label>
        <select class="form-select" id="preferred_state_id" name="preferred_state_id">
            <option value="">—</option>
            @foreach ($states as $state)
                <option value="{{ $state->id }}" @selected((string) old('preferred_state_id', $profile?->preferred_state_id) === (string) $state->id)>{{ $state->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="preferred_city_id">Preferred city</label>
        <select class="form-select" id="preferred_city_id" name="preferred_city_id">
            <option value="">—</option>
            @foreach ($cities as $city)
                <option value="{{ $city->id }}" @selected((string) old('preferred_city_id', $profile?->preferred_city_id) === (string) $city->id)>{{ $city->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="address">Address</label>
        <textarea class="form-control" id="address" name="address" rows="3">{{ old('address', $profile?->address) }}</textarea>
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-gold">{{ $isCreate ? 'Create customer' : 'Save changes' }}</button>
    <a href="{{ route('admin.customers.index') }}" class="btn btn-outline-navy">Cancel</a>
</div>
