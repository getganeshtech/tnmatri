@extends('web.layout')

@section('title', 'Reset password')

@section('content')
    <section class="shell prose-page">
        <form class="form-card form-stack" method="post" action="{{ $action ?? route('member.forgot') }}">
            @csrf
            <h1>{{ $mode === 'reset' ? 'Choose a new password' : 'Reset your password' }}</h1>
            @if($mode === 'reset')
                <label>New password <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                <label>Confirm new password <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            @else
                <label>Verified email address <input type="email" name="email" autocomplete="email" value="{{ old('email') }}" required></label>
            @endif
            <button class="button" type="submit">{{ $mode === 'reset' ? 'Save new password' : 'Email me a reset link' }}</button>
            <a href="/login">Back to sign in</a>
        </form>
    </section>
@endsection
