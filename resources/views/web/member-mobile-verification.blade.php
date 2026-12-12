@extends('web.layout')

@section('title', 'Verify your mobile number')

@section('content')
    <section class="shell prose-page">
        <div class="form-card form-stack">
            <h1>Verify your mobile number</h1>
            @if($member->mobile_verified_at)
                <p>Your mobile number is verified.</p>
            @elseif(filled($member->mobile))
                <p>Enter the six-digit code sent to your registered mobile number. The code expires after ten minutes.</p>
                <form method="post" action="{{ route('member.mobile.send') }}">
                    @csrf
                    <button class="button button-outline" type="submit">Request SMS code</button>
                </form>
                <form class="form-stack" method="post" action="{{ route('member.mobile.confirm') }}">
                    @csrf
                    <label>Verification code <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
                    @error('code') <p role="alert">{{ $message }}</p> @enderror
                    <button class="button" type="submit">Verify mobile number</button>
                </form>
            @else
                <p>There is no mobile number on this account. Contact member support for help.</p>
            @endif
            <a href="/dashboard">Back to dashboard</a>
        </div>
    </section>
@endsection
