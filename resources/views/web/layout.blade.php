<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('description', 'Thoughtful Tamil matrimony with privacy, safety and meaningful matches.')">
    <title>@yield('title', 'Tamizhan Matrimony')</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2a45ec7e" type="image/x-icon" sizes="16x16 32x32 48x48 64x64">
    @yield('metadata')
    <link rel="preload" href="{{ asset('inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v=tnmatri-20261212-2">
    <link rel="stylesheet" href="{{ asset('css/laravel-overrides.css') }}?v=mobile-hero-title-2">
    <script src="{{ asset('js/site-language.js') }}?v=3" defer></script>
</head>
@php
    $brandName = config('matrimony.brand') === 'indianmatrimony' ? 'Indian Matrimony' : 'Tamizhan Matrimony';
    $headerTime = now('Asia/Kolkata');
    $supportPhone = config('matrimony.support_phone');
    $supportChatUrl = config('matrimony.support_chat_url');
    $supportPath = session('matrimony.member_token') ? '/support' : route('support.guest', absolute: false);
    $staffMemberPreview = session('matrimony.staff_member_preview');
@endphp
<body>
    @if($staffMemberPreview)
        <aside class="staff-member-preview-banner" role="status">
            <div><strong>Staff preview active</strong><span> You are viewing this member account. Changes affect their profile.</span></div>
            <form method="post" action="{{ route('staff-member-preview.stop') }}">@csrf
                <button class="button button-small" type="submit">Return to admin</button>
            </form>
        </aside>
    @endif
    <a class="skip" href="#main">Skip to content</a>
    <div class="quick-bar">
        <div class="shell quick-row">
            <nav aria-label="Quick links">
                <a href="/faq">FAQ</a>
                <a href="/safety">Safety centre</a>
                <a href="/events">Wedding &amp; events</a>
            </nav>
            <div class="quick-tools">
                <time class="header-clock" datetime="{{ $headerTime->toIso8601String() }}" translate="no">{{ $headerTime->format('j M Y, H:i') }} IST</time>
                @if(session('matrimony.member_token'))
                    <a class="header-home" href="/" aria-label="Home" title="Home">
                        <x-heroicon-s-home aria-hidden="true" />
                    </a>
                    @if($staffMemberPreview)
                        <form method="post" action="{{ route('staff-member-preview.stop') }}">@csrf
                            <button class="button button-small header-sign-out" type="submit">Return to admin</button>
                        </form>
                    @else
                        <form method="post" action="{{ route('web.action', ['action' => 'logout']) }}">
                            @csrf
                            <button class="button button-small header-sign-out" type="submit">Sign out</button>
                        </form>
                    @endif
                @else
                    <a href="/login">Sign in</a>
                @endif
            </div>
        </div>
    </div>
    <header class="site-header">
        <div class="shell header-row">
            <a class="wordmark header-brand" href="/" aria-label="{{ $brandName }} home">
                <img class="wordmark-logo" src="{{ asset('tamizhan-wordmark.webp') }}" width="660" height="220" alt="{{ $brandName }}">
            </a>
            <nav class="desktop-header-nav" aria-label="Main navigation">
                <a href="/discover">Discover</a>
                <a href="/plans">Membership</a>
                <a href="/events">Wedding &amp; events</a>
                <a href="/safety">Safety</a>
            </nav>
            <div class="header-actions">
                <select class="site-language" id="site-language" aria-label="Website language" data-translations="{{ asset('js/site-ta.json') }}?v=9" translate="no">
                    <option value="en" lang="en">English</option>
                    <option value="ta" lang="ta">தமிழ்</option>
                </select>
                @if(session('matrimony.member_token'))
                    <a class="header-cta header-dashboard button button-small" href="/dashboard">Dashboard</a>
                @else
                    <a class="header-cta button button-small" href="/register">Join free</a>
                @endif
                <details class="mobile-menu">
                    <summary aria-label="Open menu"><span class="mobile-menu-icon" aria-hidden="true"></span></summary>
                    <nav class="mobile-menu-links" aria-label="Mobile navigation">
                        <a href="/">Home</a>
                        <a href="/discover">Discover</a>
                        <a href="/plans">Membership</a>
                        <a href="/events">Wedding &amp; events</a>
                        <a href="/safety">Safety</a>
                        @if(session('matrimony.member_token'))
                            <a class="button button-small" href="/dashboard">Dashboard</a>
                        @else
                            <a class="button button-small" href="/register">Join free</a>
                        @endif
                    </nav>
                </details>
            </div>
        </div>
    </header>
    @if(session('error') || session('success'))
        <div class="flash-message" role="{{ session('error') ? 'alert' : 'status' }}" aria-live="polite">
            @if(session('error'))<p class="notice">{{ session('error') }}</p>@endif
            @if(session('success'))<p class="success">{{ session('success') }}</p>@endif
        </div>
    @endif
    <main id="main">
        @yield('content')
    </main>
    @php($cities = ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli', 'Kanchipuram', 'Tiruvannamalai', 'Villupuram', 'Chengalpattu', 'Thiruvallur', 'Erode', 'Hosur', 'Hyderabad', 'Karur', 'Kochi', 'Mumbai', 'Nagercoil', 'Puducherry', 'Thanjavur', 'Thoothukudi', 'Tiruppur', 'Vellore'])
    <section class="city-links-block" aria-labelledby="city-links-title">
        <div class="shell">
            <p class="eyebrow">Find someone close to home</p>
            <h2 id="city-links-title">Matrimony by city</h2>
            <nav aria-label="Matrimony by city links">
                @foreach($cities as $city)
                    <a href="/matrimony/{{ str($city)->slug() }}">{{ $city }} matrimony</a>
                @endforeach
            </nav>
        </div>
    </section>
    <footer class="footer">
        <div class="shell footer-row">
            <div class="footer-brand">
                <a class="footer-wordmark" href="/">
                    <span class="wordmark"><img class="wordmark-logo" src="{{ asset('tamizhan-wordmark.webp') }}" width="660" height="220" alt="{{ $brandName }}" loading="lazy" decoding="async"></span>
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
                <a href="/events">Wedding &amp; events</a>
            </nav>
            <nav aria-label="Support">
                <strong>Support</strong>
                <a href="{{ $supportPhone ? 'tel:'.$supportPhone : $supportPath.'?channel=phone#support-ticket' }}">Phone support</a>
                <a href="{{ $supportChatUrl ?: $supportPath.'#support-conversations' }}">Chat support</a>
                <a href="{{ $supportPath }}#support-ticket">Email support (ticket support)</a>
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
                <p>Designed &amp; Developed by <a href="https://arunachalatech.in">Arunachala Web Technologies</a></p>
            </div>
        </div>
    </footer>
    @if(session('error') || session('success'))
        <script>window.setTimeout(function () { var message = document.querySelector('.flash-message'); if (message) message.classList.add('is-hidden'); }, 5200);</script>
    @endif
    <script>
        document.querySelectorAll('.password-toggle').forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var input = toggle.closest('.password-field').querySelector('input');
                var showPassword = input.type === 'password';
                input.type = showPassword ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
                toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
                toggle.title = showPassword ? 'Hide password' : 'Show password';
            });
        });

        const headerClock = document.querySelector('.header-clock');
        const indiaDateTime = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Kolkata', day: 'numeric', month: 'short', year: 'numeric',
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
        });
        function updateHeaderClock() {
            const currentTime = new Date();
            headerClock.dateTime = currentTime.toISOString();
            headerClock.textContent = indiaDateTime.format(currentTime) + ' IST';
        }
        updateHeaderClock();
        window.setInterval(updateHeaderClock, 15000);

        const otherCity = document.querySelector('[data-other-city]');
        if (otherCity) {
            const city = otherCity.closest('form').elements.city;
            const input = otherCity.querySelector('input');
            function updateOtherCity() {
                const custom = city.value === '__other';
                otherCity.hidden = !custom;
                input.disabled = !custom;
                input.required = custom;
            }
            city.addEventListener('change', updateOtherCity);
            updateOtherCity();
        }
        document.querySelectorAll('[data-copy-address]').forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                var source = document.querySelector(checkbox.dataset.sourceAddress);
                var target = document.querySelector(checkbox.dataset.copyAddress);
                if (source && target && checkbox.checked) target.value = source.value;
            });
        });
    </script>
</body>
</html>
