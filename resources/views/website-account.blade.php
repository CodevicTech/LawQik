@extends('layouts.website')

@section('title', 'My account | LawQik')

@section('content')
<section class="page-top"><div class="shell">
    <h1>My account</h1>
    <p>{{ $customer->name }} · {{ $customer->email }}</p>
    <div class="actions">
        <a class="button button-primary" href="{{ route('website.service', 'orders') }}">My orders</a>
        <a class="button button-light" href="{{ route('website.questions', ['mine' => 1]) }}">My questions</a>
    </div>
</div></section>
<div class="shell page-content">
    <section class="readable" aria-labelledby="profile-title">
        <h2 id="profile-title">Profile details</h2>
        @if (session('account_status'))<p class="notice" role="status">{{ session('account_status') }}</p>@endif
        @if ($errors->any())<p class="notice notice-error" role="alert">{{ $errors->first() }}</p>@endif
        <form action="{{ route('website.account.update') }}" method="post" class="stack-form">
            @csrf
            @method('PUT')
            <label class="field">Date of birth<input type="date" name="date_of_birth" value="{{ old('date_of_birth', $profile->date_of_birth?->format('Y-m-d')) }}"></label>
            <label class="field">Gender<input name="gender" maxlength="20" value="{{ old('gender', $profile->gender) }}"></label>
            <label class="field">Address<textarea name="address" rows="3">{{ old('address', $profile->address) }}</textarea></label>
            <div><button type="submit" class="button button-primary">Save profile</button></div>
        </form>
    </section>
    <section class="service-group" id="account-notifications" aria-labelledby="notifications-title">
        <div class="section-heading">
            <h2 id="notifications-title">Notifications</h2>
            @if ($notifications->isNotEmpty())
                <form action="{{ route('website.account.notifications.read') }}" method="post">
                    @csrf
                    <button type="submit" class="button button-light">Mark all as read</button>
                </form>
            @endif
        </div>
        <div class="directory-grid">
            @forelse ($notifications as $notification)
                <article class="listing-card">
                    @unless ($notification->read_at)<span class="tag">Unread</span>@endunless
                    <h3>{{ $notification->title }}</h3>
                    <p>{{ $notification->body }}</p>
                    <time datetime="{{ $notification->created_at?->toIso8601String() }}">{{ $notification->created_at?->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST</time>
                </article>
            @empty
                <p>No notifications yet.</p>
            @endforelse
        </div>
        {{ $notifications->links('website-pagination') }}
    </section>
</div>
@endsection
