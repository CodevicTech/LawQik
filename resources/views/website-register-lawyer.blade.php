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
        <form enctype="multipart/form-data" method="post" action="{{ route('website.lawyer.register.store') }}" style="max-width: 36rem">
            @csrf
            @foreach ($errors->all() as $message)
                <p role="alert">{{ $message }}</p>
            @endforeach
            <div id="identity"><h2>1. Account details</h2>
            <label class="field">Full name<input name="name" value="{{ old('name') }}" maxlength="150" autocomplete="name" required></label>
            <label class="field">Professional display name<input name="display_name" value="{{ old('display_name') }}" maxlength="150" required></label>
            <label class="field">Username<input name="username" value="{{ old('username') }}" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z][A-Za-z0-9._]{2,29}" required></label>
            <label class="field">Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="190" required></label>
            <label class="field">Phone with country code<input type="tel" name="phone_e164" value="{{ old('phone_e164') }}" autocomplete="tel" maxlength="20" required></label>
            <label class="field">Password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
            <label class="field">Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
            <button class="button button-primary" id="next-step" type="button">Continue to practice details</button>
            </div>
            <div id="practice" hidden><h2>2. Practice details</h2>
            <label class="field">Public profile photo (optional, up to 5 MB)<input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
            @include('practice-fields')
            <label class="field">Bar registration number<input name="bar_registration_number" value="{{ old('bar_registration_number') }}" maxlength="80"></label>
            <label class="field">Bar council<input name="bar_council" value="{{ old('bar_council') }}" maxlength="150"></label>
            <button class="button" type="button" id="previous-step">Back</button>
            <button class="button button-primary">Create lawyer account</button>
            </div>
        </form>
        <script>
        (() => {
            const first = document.getElementById('identity'), last = document.getElementById('practice');
            const change = second => {first.hidden = second; last.hidden = !second; first.parentElement.scrollIntoView();};
            const next = document.getElementById('next-step');
            next.onclick = () => {
                for (const input of first.querySelectorAll('input')) if (!input.reportValidity()) return;
                change(true);
            };
            first.addEventListener('keydown', e => {if (e.key === 'Enter') {e.preventDefault(); next.click();}});
            document.getElementById('previous-step').onclick = () => change(false);
        })();
        </script>
    @endif
    </div>
</section>
@endsection
