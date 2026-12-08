<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('description', 'Thoughtful Tamil matrimony with privacy, safety and meaningful matches.')">
    <title>@yield('title', 'Tamizhan Matrimony')</title>
    <link rel="preload" href="{{ asset('inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <link rel="stylesheet" href="{{ asset('css/laravel-overrides.css') }}">
</head>
@php
    $brandName = config('matrimony.brand') === 'indianmatrimony' ? 'Indian Matrimony' : 'Tamizhan Matrimony';
@endphp
<body>
    <a class="skip" href="#main">Skip to content</a>
    <div class="quick-bar">
        <div class="shell quick-row">
            <nav aria-label="Quick links">
                <a href="/faq">FAQ</a>
                <a href="/safety">Safety centre</a>
                <a href="/events">Wedding &amp; events</a>
            </nav>
            <div class="quick-tools">
                <span class="header-clock">A thoughtful way to meet</span>
                @if(session('matrimony.member_token'))
                    <a href="/dashboard">My account</a>
                    <form method="post" action="{{ route('web.action', ['action' => 'logout']) }}">
                        @csrf
                        <button class="button button-small" type="submit">Sign out</button>
                    </form>
                @else
                    <a href="/login">Sign in</a>
                @endif
            </div>
        </div>
    </div>
    <header class="site-header">
        <div class="shell header-row">
            <a class="wordmark" href="/" aria-label="{{ $brandName }} home">
                <img class="wordmark-logo" src="{{ asset('tamizhan-matrimony-logo.png') }}" alt="{{ $brandName }}">
            </a>
            <nav class="desktop-header-nav" aria-label="Main navigation">
                <a href="/discover">Discover</a>
                <a href="/plans">Membership</a>
                <a href="/events">Wedding &amp; events</a>
                <a href="/safety">Safety</a>
                @if(session('matrimony.member_token'))
                    <a href="/dashboard">Dashboard</a>
                @else
                    <a class="button button-small" href="/register">Join free</a>
                @endif
            </nav>
            <nav class="mobile-header-actions" aria-label="Account navigation">
                @if(session('matrimony.member_token'))
                    <a class="button button-small" href="/dashboard">Dashboard</a>
                @else
                    <a class="button button-small" href="/register">Join free</a>
                @endif
            </nav>
        </div>
    </header>
    @if(session('error') || session('success'))
        <div class="shell flash-message" role="{{ session('error') ? 'alert' : 'status' }}">
            @if(session('error'))<p class="notice">{{ session('error') }}</p>@endif
            @if(session('success'))<p class="success">{{ session('success') }}</p>@endif
        </div>
    @endif
    <main id="main">
        @yield('content')
    </main>
    <footer class="footer">
        <div class="shell footer-row">
            <div class="footer-brand">
                <a class="footer-wordmark" href="/">
                    <span class="wordmark"><img class="wordmark-logo" src="{{ asset('tamizhan-matrimony-logo.png') }}" alt="{{ $brandName }}"></span>
                </a>
                <p>Meet with care. Connect with confidence.</p>
                <p class="footer-site">A respectful space for meaningful relationships.</p>
            </div>
            <nav aria-label="Explore">
                <strong>Explore</strong>
                <a href="/discover">Discover</a>
                <a href="/plans">Membership plans</a>
                <a href="/matrimony/chennai">Chennai matrimony</a>
                <a href="/matrimony/coimbatore">Coimbatore matrimony</a>
            </nav>
            <nav aria-label="Help and safety">
                <strong>Help &amp; safety</strong>
                <a href="/safety">Safety centre</a>
                <a href="/faq">Frequently asked questions</a>
                <a href="/support">Member support</a>
                <a href="/events">Wedding &amp; events</a>
            </nav>
            <nav aria-label="Policies">
                <strong>Policies</strong>
                <a href="/privacy-policy">Privacy policy</a>
                <a href="/terms">Terms of use</a>
                <a href="/login">Member sign in</a>
                <a href="/register">Create a profile</a>
            </nav>
        </div>
        <div class="footer-credits">
            <div class="shell footer-credits-row">
                <p>&copy; {{ date('Y') }} {{ $brandName }}. All rights reserved.</p>
                <p>Profiles are moderated. You control what you share.</p>
            </div>
        </div>
    </footer>
</body>
</html>
