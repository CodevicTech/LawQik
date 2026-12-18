@extends('layouts.website')
@section('title', 'Register as a lawyer')
@section('content')
<section class="shell account-shell">
    <div class="account-card">
    <img src="{{ asset('assets/lawqik-wordmark.png') }}" width="152" height="33" alt="LawQik">
    <h1>Register as a lawyer</h1>
    @if (session('registered'))
        <p role="status">Your account was created. Sign in to the LawQik Lawyer app to complete your profile and submit your verification documents.</p>
    @else
        <form method="post" action="{{ route('website.lawyer.register.store') }}" style="max-width: 36rem">
            @csrf
            @foreach ($errors->all() as $message)
                <p role="alert">{{ $message }}</p>
            @endforeach
            <label class="field">Full name<input name="name" value="{{ old('name') }}" maxlength="150" autocomplete="name" required></label>
            <label class="field">Professional display name<input name="display_name" value="{{ old('display_name') }}" maxlength="150" required></label>
            <label class="field">Username<input name="username" value="{{ old('username') }}" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z][A-Za-z0-9._]{2,29}" required></label>
            <label class="field">Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="190" required></label>
            <label class="field">Phone with country code<input type="tel" name="phone_e164" value="{{ old('phone_e164') }}" autocomplete="tel" maxlength="20" required></label>
            <label class="field">Bar registration number<input name="bar_registration_number" value="{{ old('bar_registration_number') }}" maxlength="80"></label>
            <label class="field">Bar council<input name="bar_council" value="{{ old('bar_council') }}" maxlength="150"></label>
            <label class="field">Password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
            <label class="field">Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
            <button class="button button-primary">Create lawyer account</button>
        </form>
    @endif
    </div>
</section>
@endsection
