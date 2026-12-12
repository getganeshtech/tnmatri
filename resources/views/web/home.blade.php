@extends('web.layout')

@php
    $isIndianBrand = config('matrimony.brand') === 'indianmatrimony';
    $siteName = $isIndianBrand ? 'Indian Matrimony' : 'Tamizhan Matrimony';
    $homeTitle = $siteName.($isIndianBrand ? ' | Find a Life Partner' : ' | Tamil Matrimony');
    $homeDescription = $isIndianBrand
        ? 'Indian Matrimony is a matchmaking service with profile reviews, privacy controls and membership options.'
        : 'Tamizhan Matrimony helps Tamil singles in India and abroad find a life partner. Create a free profile, browse approved previews and choose what to share.';
    $homeUrl = rtrim(config('app.url'), '/').'/';
    $websiteSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => $siteName,
        'url' => $homeUrl,
        'description' => $homeDescription,
        'publisher' => [
            '@type' => 'Organization',
            'name' => $siteName,
            'url' => $homeUrl,
        ],
    ];
@endphp
@section('title', $homeTitle)
@section('description', $homeDescription)

@section('metadata')
    <link rel="canonical" href="{{ $homeUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $homeTitle }}">
    <meta property="og:description" content="{{ $homeDescription }}">
    <meta property="og:url" content="{{ $homeUrl }}">
    <meta property="og:image" content="{{ $homeUrl }}matrimony-courtyard.webp">
    <script type="application/ld+json">{!! Illuminate\Support\Js::encode($websiteSchema) !!}</script>
@endsection

@section('content')
    @php
        $hero = collect($banners)->firstWhere('preset', 'courtyard') ?? ($banners[0] ?? []);
    @endphp
    @if($apiErrors)
        <div class="shell api-notices">
            @foreach($apiErrors as $message)<p class="notice" role="status">{{ $message }}</p>@endforeach
        </div>
    @endif
    <section class="home-hero">
        <div class="shell hero-grid">
            <div class="hero-slider">
                <img class="hero-image" src="{{ asset('matrimony-courtyard.webp') }}?v=1"
                    srcset="{{ asset('matrimony-courtyard-480.webp') }}?v=1 480w, {{ asset('matrimony-courtyard-720.webp') }}?v=1 720w, {{ asset('matrimony-courtyard.webp') }}?v=1 1440w"
                    sizes="(max-width: 680px) calc(100vw - 2rem), (max-width: 840px) calc(100vw - 21.5rem), (max-width: 1208px) calc(97.4vw - 22rem), 824px"
                    width="1440" height="960" alt="" fetchpriority="high">
                <div class="hero-copy">
                    <p class="eyebrow">{{ $siteName }}</p>
                    <h1>{{ $hero['title'] ?? 'Meet someone who feels right for your life.' }}</h1>
                    <p>{{ $hero['description'] ?? 'Share what matters to you, explore compatible profiles and take each conversation at your own pace.' }}</p>
                    <div class="actions">
                        <a class="button" href="/register">Create your free profile</a>
                        <a class="button button-outline" href="/safety">How we keep members safer</a>
                    </div>
                </div>
            </div>
            <aside class="signup-card" aria-labelledby="signup-title">
                <span class="signup-accent"></span>
                <h2 id="signup-title">Start your profile</h2>
                <p>A few details are all you need to begin.</p>
                <form class="signup-form form-stack" method="post" action="{{ route('web.action', ['action' => 'register']) }}">
                    @csrf
                    <label>Name <input name="name" autocomplete="name" maxlength="50" value="{{ old('name') }}" required></label>
                    <label>Email address <input name="email" type="email" autocomplete="email" maxlength="190" value="{{ old('email') }}" required></label>
                    <label>Mobile number <input name="mobile" type="tel" autocomplete="tel" maxlength="30" value="{{ old('mobile') }}" required></label>
                    <button class="button" type="submit">Create profile</button>
                </form>
                <p class="signup-login">Already a member? <a href="/login">Sign in</a></p>
            </aside>
        </div>
    </section>

    <section class="feature-strip" aria-label="Our approach">
        <div class="shell feature-grid">
            <div>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><path d="M24 4 39 10v12c0 10.1-6.1 17.1-15 22C15.1 39.1 9 32.1 9 22V10L24 4Z" /><path d="m16.5 23.5 5 5 10-10.5" /></svg>
                </span>
                <span><strong>Profiles are reviewed</strong><small>Our team moderates member profiles.</small></span>
            </div>
            <div>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><rect x="9" y="21" width="30" height="22" rx="4" /><path d="M16 21v-7a8 8 0 0 1 16 0v7" /><circle cx="24" cy="31" r="2" /><path d="M24 33v4" /></svg>
                </span>
                <span><strong>Your privacy matters</strong><small>You choose what to share and when.</small></span>
            </div>
            <div>
                <span class="feature-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><path d="M24 41 8.5 26.2C-.7 16.9 12.2 4.2 24 15.1 35.8 4.2 48.7 16.9 39.5 26.2L24 41Z" /><path d="M9 25h8l4-7 6 13 4-6h8" /></svg>
                </span>
                <span><strong>Connect at your pace</strong><small>Respectful tools for every step.</small></span>
            </div>
        </div>
    </section>

    <section class="shell home-section">
        <h2>Thoughtful tools for your journey</h2>
        <div class="service-grid">
            <article class="service-card">
                <span class="service-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><circle cx="21" cy="21" r="13" /><path d="m31 31 10 10M16 21h10M21 16v10" /></svg>
                </span>
                <h3>Discover with intention</h3>
                <p>Use your preferences to find profiles that fit what matters to you.</p>
                <a class="text-link" href="/discover">Explore profiles</a>
            </article>
            <article class="service-card">
                <span class="service-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><path d="M24 41 8.5 26.2C-.7 16.9 12.2 4.2 24 15.1 35.8 4.2 48.7 16.9 39.5 26.2L24 41Z" /><path d="m17 25 4-5 5 9 4-5h5" /></svg>
                </span>
                <h3>Meaningful matches</h3>
                <p>See suggested profiles and decide when you are ready to connect.</p>
                <a class="text-link" href="/register">Build your profile</a>
            </article>
            <article class="service-card">
                <span class="service-icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" focusable="false"><path d="M8 11h32v23H23l-9 7v-7H8V11Z" /><path d="M17 21h14M17 27h9" /></svg>
                </span>
                <h3>Support when you need it</h3>
                <p>Find practical guidance on privacy, safety and account support.</p>
                <a class="text-link" href="/safety">Visit our safety centre</a>
            </article>
        </div>
    </section>

    <section class="popular-services" aria-labelledby="popular-services-title">
        <div class="shell">
            <h2 id="popular-services-title">Our Popular Services</h2>
            <div class="popular-services-grid">
                @foreach([
                    ['matrimony-couple.webp', 'By mother tongue', 'Set your preferred languages to find someone you can connect with naturally.', '/profile/preferences', 'Set language preferences'],
                    ['event-quote-promo.webp', 'Community and traditions', 'Share the language, faith and traditions that matter to you in your profile.', '/profile?edit=1&step=2', 'Update your profile'],
                    ['matrimony-courtyard.webp', 'By city', 'Browse approved profile previews in Chennai, Coimbatore, Madurai and other cities.', '#browse-by-city', 'Browse cities'],
                    ['matrimony-newsletter.webp', 'For Tamils living abroad', 'Tell our matchmaking team where you live and what you are looking for.', '/assisted', 'Explore assisted matchmaking'],
                ] as [$image, $heading, $description, $link, $action])
                    <article class="popular-service">
                        <img src="{{ asset($image) }}" width="640" height="360" alt="" loading="lazy" decoding="async">
                        <div class="popular-service-copy">
                            <h3>{{ $heading }}</h3>
                            <p>{{ $description }}</p>
                            <a class="text-link" href="{{ $link }}">{{ $action }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="preview-section">
        <div class="shell">
            <div class="preview-showcase-heading">
                <div>
                    <p class="eyebrow">Thoughtful introductions</p>
                    <h2>Meet members across Tamil Nadu</h2>
                </div>
                <p class="preview-paywall-note"><strong>Privacy comes first.</strong><span>These previews show limited details. Sign in to connect.</span></p>
            </div>
            @foreach(['men' => 'Grooms', 'women' => 'Brides'] as $group => $label)
                <section class="preview-group preview-group-{{ $group }}" aria-labelledby="preview-{{ $group }}-title">
                    <header class="preview-group-heading">
                        <span class="preview-group-mark" aria-hidden="true">{{ $group === 'men' ? 'G' : 'B' }}</span>
                        <div>
                            <p class="eyebrow">{{ $label }}</p>
                            <h2 id="preview-{{ $group }}-title">Profiles to discover</h2>
                        </div>
                    </header>
                    <p class="preview-group-description">Browse public previews from approved members. Sign in to connect.</p>
                    @if(!empty($profiles[$group]))
                        <div class="preview-grid preview-grid-home">
                            @foreach(array_slice($profiles[$group], 0, 4) as $candidate)
                                @include('web.profile-card', ['candidate' => $candidate, 'isMemberCard' => false, 'isPreviewLayout' => true])
                            @endforeach
                        </div>
                    @else
                        <p class="preview-empty">New approved profiles will appear here soon.</p>
                    @endif
                </section>
            @endforeach
        </div>
    </section>

    @php
        $cityPins = array_filter($cities, fn (array $city) => $city['pin']);
        $otherCities = array_filter($cities, fn (array $city) => !$city['pin']);
    @endphp
    <section class="city-section" id="browse-by-city">
        <div class="shell city-layout">
            <div class="city-directory">
                <p class="eyebrow">Across Tamil Nadu</p>
                <h2>Find a connection close to home</h2>
                <p>Explore matrimony profiles by city, or create a profile to begin matching.</p>
                <nav aria-label="Matrimony by city">
                    @foreach($cityPins as $city)
                        <a href="{{ $city['href'] }}">{{ $city['name'] }}</a>
                    @endforeach
                </nav>
                @if($otherCities)
                    <h3>More cities</h3>
                    <nav aria-label="Matrimony in more cities">
                        @foreach($otherCities as $city)
                            <a href="{{ $city['href'] }}">{{ $city['name'] }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>
            <figure class="city-map">
                <svg class="city-map-svg" viewBox="0 0 570 500" role="group" aria-labelledby="city-map-title">
                    <title id="city-map-title">Explore matrimony profiles by Tamil Nadu city</title>
                    <image href="{{ asset('tamil-nadu-map.svg') }}" x="0" y="0" width="570" height="500" aria-hidden="true" />
                    @foreach($cityPins as $city)
                        @php([$x, $y] = $city['pin'])
                        <a class="city-pin" href="{{ $city['href'] }}" aria-label="{{ $city['name'] }} matrimony" @if(count($city['pin']) === 2) data-secondary-pin @endif>
                            <title>{{ $city['name'] }}</title>
                            @if(isset($city['pin'][2]))
                                <path d="M{{ $x }} {{ $y }} L{{ $city['pin'][2] }} {{ $city['pin'][3] }}" />
                            @endif
                            <circle class="pin-target" cx="{{ $x }}" cy="{{ $y }}" r="{{ isset($city['pin'][2]) ? 12 : 8 }}" />
                            <circle class="pin-dot" cx="{{ $x }}" cy="{{ $y }}" r="{{ isset($city['pin'][2]) ? 4.25 : 4 }}" />
                            <text x="{{ $city['pin'][2] ?? $x + 10 }}" y="{{ $city['pin'][3] ?? $y - 7 }}">{{ $city['name'] }}</text>
                        </a>
                    @endforeach
                </svg>
            </figure>
        </div>
    </section>

    <section class="shell home-section home-faq">
        <div class="home-faq-header"><h2>A few things to know</h2><a class="button button-outline button-small" href="/faq">All questions and answers</a></div>
        <dl class="home-faq-grid">
            <div><dt>Can I join for free?</dt><dd>Yes. Create a profile and complete the initial steps before choosing whether to explore membership options.</dd></div>
            <div><dt>Who can see my information?</dt><dd>You can manage discoverability and contact sharing from your profile privacy settings.</dd></div>
            <div><dt>How are profiles reviewed?</dt><dd>Profiles are moderated before they become discoverable to other members.</dd></div>
        </dl>
    </section>

    @unless($isIndianBrand)
        @include('web.app-download')
    @endunless

    <section class="shell email-signup">
        <div class="email-signup-layout">
            <div class="email-signup-art"><img src="{{ asset('matrimony-newsletter.webp') }}" alt="" loading="lazy"></div>
            <div class="email-signup-content">
                <p class="eyebrow">Stay in touch</p><h2>Thoughtful guidance for your journey</h2>
                <p>Leave your email if you would like to hear from us.</p>
                <form class="email-signup-form" method="post" action="{{ route('web.action', ['action' => 'email-subscription']) }}">
                    @csrf
                    <label class="sr-only" for="newsletter-email">Email address</label>
                    <input id="newsletter-email" name="email" type="email" maxlength="190" placeholder="you@example.com" required>
                    <button class="button" type="submit">Subscribe</button>
                </form>
            </div>
        </div>
    </section>
@endsection
