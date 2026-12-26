@extends('layouts.website')
@php
    $screen = $screen ?? request()->route('screen');
    $title = match ($screen) {
        'register' => 'Create your account',
        'google-link' => 'Connect Google to LawQik',
        'recover' => 'Reset your password',
        'verify-codes' => 'Verify both codes',
        'new-password' => 'Choose a new password',
        default => 'Sign in to LawQik',
    };
@endphp
@section('title', $title)
@section('content')
<section class="shell account-shell">
    <div class="account-card">
        <img src="{{ asset('assets/lawqik-wordmark.png') }}" width="152" height="33" alt="LawQik">
        <h1>{{ $title }}</h1>
        @if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
        @foreach($errors->all() as $message)<p class="account-error" role="alert">{{ $message }}</p>@endforeach
        @if ($screen === 'login')
            <form method="post" action="{{ route('website.sign-in') }}">
                @csrf
                <input type="hidden" name="next" value="{{ request('next') }}">
                <input type="hidden" name="lawyer" value="{{ request()->integer('lawyer') ?: '' }}">
                <label class="field">Username, email or mobile<input name="identity" value="{{ old('identity') }}" autocomplete="username" required></label>
                <label class="field">Password<input name="password" type="password" autocomplete="current-password" required></label>
                <button class="button button-primary">Sign in</button>
            </form>
            <a class="button google-auth-link" href="{{ route('website.google.start', ['intent' => 'login', 'surface' => 'laravel']) }}">
                <img src="{{ asset('assets/google-g.png') }}" width="20" height="20" alt=""> Sign in with Google
            </a>
            <div class="account-links"><a href="{{ route('website.customer.recovery') }}">Forgot password?</a><a href="{{ route('website.customer.register') }}">Create an account</a></div>
        @elseif ($screen === 'register')
            <form method="post" action="{{ route('website.customer.register.store') }}">
                @csrf
                <label class="field">Full name<input name="name" value="{{ old('name') }}" autocomplete="name" required></label>
                <label class="field">Username<input name="username" value="{{ old('username') }}" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z][A-Za-z0-9._]{2,29}" required></label>
                <label class="field">Email address<input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
                <label class="field">Mobile with country code<input name="phone_e164" type="tel" value="{{ old('phone_e164') }}" autocomplete="tel" placeholder="+91" required></label>
                <label class="field">Password<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
                <label class="field">Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required></label>
                <button class="button button-primary">Create account</button>
            </form>
            <a class="button google-auth-link" href="{{ route('website.google.start', ['intent' => 'signup', 'surface' => 'laravel']) }}">
                <img src="{{ asset('assets/google-g.png') }}" width="20" height="20" alt=""> Sign up with Google
            </a>
            <div class="account-links"><a href="{{ route('website.customer.login') }}">Sign in</a><a href="{{ route('website.lawyer.register') }}">Register as a lawyer</a></div>
        @elseif ($screen === 'google-link')
            <p>There is already a LawQik account for {{ $googleEmail }}. Confirm your LawQik password to connect it to Google.</p>
            <form method="post" action="{{ route('website.google.link') }}">
                @csrf
                <input type="email" autocomplete="username" value="{{ $googleEmail }}" hidden>
                <label class="field">LawQik password<input name="password" type="password" autocomplete="current-password" required></label>
                <button class="button button-primary">Connect Google and sign in</button>
            </form>
            <div class="account-links"><a href="/login/">Cancel</a></div>
        @else
            <form method="post" action="{{ route('website.customer.recovery.store') }}">
                @csrf
                @if ($screen === 'recover')
                    <input type="hidden" name="step" value="identify">
                    <p>Enter your account details to request separate codes by email and SMS.</p>
                    <label class="field">Username, email or mobile<input name="identifier" value="{{ old('identifier') }}" autocomplete="username" required></label>
                    <button class="button button-primary">Send codes</button>
                @elseif ($screen === 'verify-codes')
                    <input type="hidden" name="step" value="verify">
                    <p>Enter the code sent to your registered email and the code sent to your mobile.</p>
                    <label class="field">Email code<input name="email_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label>
                    <label class="field">SMS code<input name="sms_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
                    <button class="button button-primary">Verify codes</button>
                @else
                    <input type="hidden" name="step" value="reset">
                    <label class="field">New password<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                    <label class="field">Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                    <button class="button button-primary">Save password</button>
                @endif
            </form>
            <form class="account-links" method="post" action="{{ route('website.customer.recovery.store') }}">
                @csrf
                <a href="{{ route('website.customer.login') }}">Back to sign in</a>
                @if ($screen !== 'recover')<button class="button button-light" name="step" value="restart">Start again</button>@endif
            </form>
        @endif
    </div>
</section>
@endsection
