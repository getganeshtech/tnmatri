<section @class(['shell', 'prose-page', 'membership-page' => $page === 'plans'])>
    @foreach($apiErrors as $message)<p class="notice" role="status">{{ $message }}</p>@endforeach

    @if($page === 'city')
        <p class="city-crumb"><a href="/">Home</a><span>›</span><a href="/matrimony/chennai">Tamil matrimony</a><span>›</span>{{ $cityName }}</p>
        <div class="city-intro">
            <div class="city-intro-copy"><p class="eyebrow">Matrimony in {{ $cityName }}</p><h1>Meet Tamil matrimony profiles in {{ $cityName }}</h1><p>Browse a limited preview of approved members. Create a profile to explore full details and connect with members.</p><div class="actions"><a class="button" href="/register">Create your profile</a><a class="button button-outline" href="/login">Member sign in</a></div></div>
            <div class="city-intro-art"><img src="{{ asset('matrimony-couple.webp') }}" alt="A couple celebrating together" loading="lazy"></div>
        </div>
        @php
            $cityProfiles = $apiData['profiles']['data'] ?? [];
        @endphp
        @foreach(['men' => 'Grooms', 'women' => 'Brides'] as $group => $label)
            @if(!empty($cityProfiles[$group]))
                <section class="home-section"><h2>{{ $label }} in {{ $cityName }}</h2><div class="preview-grid preview-grid-city">
                    @foreach(array_slice($cityProfiles[$group], 0, 8) as $candidate)
                        @include('web.profile-card', ['candidate' => $candidate, 'isMemberCard' => false, 'isPreviewLayout' => true])
                    @endforeach
                </div></section>
            @endif
        @endforeach
    @elseif($page === 'plans' || $page === 'boost-packages')
        @php
            $items = $page === 'plans' ? ($records['plans'] ?? []) : ($records['packages'] ?? []);
        @endphp
        <header class="plans-intro">
            @if($page !== 'plans')<p class="eyebrow">Clear choices, no pressure</p>@endif
            <h1>{{ $title }}</h1>
            <p>Choose an option that fits your journey. Your profile remains under your control.</p>
        </header>
        <div class="plans-catalog">
            @if($items)
                <div class="plans-grid">
                    @foreach($items as $item)
                        <article class="plan-card" data-plan="{{ $item['slug'] ?? '' }}">
                            <div class="plan-heading"><h2>{{ $item['name'] ?? 'Option' }}</h2>
                                <p>{{ isset($item['amount_minor']) ? '₹'.number_format($item['amount_minor'] / 100, 0) : '' }}</p>
                                @if($page !== 'plans' && isset($item['duration_hours']))<span>{{ $item['duration_hours'] % 24 === 0 ? intdiv($item['duration_hours'], 24).' days' : $item['duration_hours'].' hours' }}</span>@endif
                            </div>
                            <dl class="plan-details">
                                @if($page === 'plans')
                                    @include('web.membership-duration', ['hours' => $item['duration_hours'] ?? null])
                                @endif
                                @foreach($item as $key => $value)
                                    @continue($page === 'plans' && in_array($key, ['duration_hours', 'available'], true))
                                    @if(!in_array($key, ['slug', 'name', 'amount_minor'], true) && is_scalar($value))
                                        <div><dt>{{ ucwords(str_replace('_', ' ', $key)) }}</dt><dd>{{ $value }}</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                            @if($page === 'plans' && !($item['available'] ?? true))
                                <p class="plan-action">Currently unavailable</p>
                            @else
                                <a class="button button-outline plan-action" href="/register">Create a profile to continue</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            @else
                <p class="empty">Options are temporarily unavailable. Please check back soon.</p>
            @endif
        </div>
        <p>Membership options are available to approved profiles. See <a href="/faq">frequently asked questions</a> or <a href="/safety">safety guidance</a> before you decide.</p>
    @elseif($page === 'search-listings')
        <p class="eyebrow">Limited public directory</p><h1>Member search listings</h1>
        <p>These listings contain only profile codes. Sign in to explore profiles that are available to you.</p>
        @php
            $codes = $apiData['listings']['profiles'] ?? [];
        @endphp
        @if($codes)
            <ul class="listing-grid">@foreach($codes as $code)<li><a href="{{ url('/search-listings/'.$code) }}">{{ $code }}</a></li>@endforeach</ul>
        @else<p class="empty">There are no public listings to show right now.</p>@endif
        <a class="button" href="/register">Create a profile</a>
    @elseif($page === 'listing')
        <p class="eyebrow">Public search listing</p><h1>{{ $apiData['listing']['profile_code'] ?? 'Member listing' }}</h1>
        <p>Limited profile preview. Sign in to discover members and manage your preferences.</p>
        @if(isset($apiData['listing']['city']))<p>City: {{ $apiData['listing']['city'] }}</p>@endif
        <div class="actions"><a class="button" href="/login">Sign in</a><a class="button button-outline" href="/register">Join free</a></div>
    @elseif($page === 'events')
        <section class="events-intro"><div class="events-intro-grid">
            <div><p class="eyebrow">Wedding &amp; events</p><h1>Make room for what matters on your special day.</h1><p>Tell us what you are planning and our team can help coordinate trusted event services.</p><nav><a class="button" href="/events/quote">Request a quote</a><a class="button button-outline" href="/safety">How we work</a></nav></div>
            <div class="events-photo"><img src="{{ asset('event-quote-venue.webp') }}" alt="A wedding venue prepared for a celebration" loading="lazy"></div>
        </div></section>
        <div class="events-content">
            <div class="events-checklists">
                <section class="event-checklist"><h2>Plan at your pace</h2><p>Start with your event date, city and guest count. You can share more details when you are ready.</p></section>
                <section class="event-checklist"><h2>Choose what you need</h2><p>Ask about catering, decoration, music, photography, venue coordination and guest logistics.</p></section>
            </div>
            <a class="button" href="/events/quote">Request an event quote</a>
        </div>
    @elseif($page === 'quote')
        <div class="form-card event-enquiry-card">
            <p class="eyebrow">Wedding &amp; events</p><h1>Request an event quote</h1><p>Share only the information needed for our team to follow up about your event.</p>
                <form class="form-stack event-enquiry-form" method="post" action="{{ route('web.action', ['action' => 'event-quote']) }}">
                    @csrf
                    <label>Event type <select name="kind" required><option value="">Choose one</option><option value="engagement">Engagement</option><option value="wedding">Wedding</option><option value="reception">Reception</option><option value="other">Other event</option></select></label>
                    <label>Event date <input type="date" name="event_date" min="{{ now('Asia/Kolkata')->toDateString() }}"></label>
                    @php
                        $eventCities = config('event-cities');
                        $previousCity = old('city');
                    @endphp
                    <label>City <select name="city" required>
                        <option value="">Choose a city</option>
                        @foreach($eventCities as $region => $cities)
                            <optgroup label="{{ $region }}">
                                @foreach($cities as $city)<option value="{{ $city }}" @selected($previousCity === $city)>{{ $city }}</option>@endforeach
                            </optgroup>
                        @endforeach
                        <option value="__other" @selected($previousCity === '__other')>Other city</option>
                    </select></label>
                    <label data-other-city>Other city name <input name="other_city" value="{{ old('other_city') }}" maxlength="80"></label>
                    <label>Venue status <select name="venue_status"><option value="">Choose one</option><option value="confirmed">Venue confirmed</option><option value="shortlisting">Still deciding</option><option value="need_help">Need help finding a venue</option></select></label>
                    <label>Venue name <input name="venue" maxlength="150"></label>
                    <label>Expected guests <input type="number" name="guest_count" min="1" max="10000"></label>
                    <label>Budget in rupees <input type="number" name="budget_rupees" min="1" max="100000000"></label>
                    <fieldset><legend>Services you are interested in</legend>
                        @foreach(['catering' => 'Catering', 'decoration' => 'Decoration and lighting', 'orchestra' => 'Live orchestra', 'ceremony_music' => 'Traditional ceremony music', 'dj' => 'DJ and sound system', 'photo_video' => 'Photography and video', 'drone_shoot' => 'Drone shoot', 'venue' => 'Venue coordination', 'guest_logistics' => 'Guest transport or accommodation', 'other' => 'Other arrangements'] as $value => $label)
                            <label class="check"><input type="checkbox" name="services[]" value="{{ $value }}"> {{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <label>Contact name <input name="contact_name" maxlength="100" required></label>
                    <label>Contact phone <input type="tel" name="contact_phone" inputmode="tel" autocomplete="tel" maxlength="20" required></label>
                    <label>Alternate phone <input type="tel" name="alternate_phone" inputmode="tel" autocomplete="tel-national" maxlength="20"></label>
                    <label>Contact email <input type="email" name="contact_email" maxlength="190"></label>
                    <label class="event-enquiry-full">Address <textarea name="contact_address" maxlength="400" rows="3"></textarea></label>
                    <label class="event-enquiry-full">Notes <textarea name="request_notes" maxlength="2000" rows="4"></textarea></label>
                    <button class="button" type="submit">Send request</button>
                </form>
        </div>
        @if(session('success'))
            <dialog class="event-quote-success" data-event-quote-success aria-labelledby="event-quote-success-title" aria-describedby="event-quote-success-message">
                <h2 id="event-quote-success-title">Request sent successfully</h2>
                <p id="event-quote-success-message">{{ session('success') }}</p>
                <button class="button" type="button" data-close-event-quote>Close</button>
            </dialog>
            <script>
                (() => {
                    const dialog = document.querySelector('[data-event-quote-success]');
                    if (!dialog) return;
                    dialog.showModal();
                    dialog.querySelector('[data-close-event-quote]').addEventListener('click', () => dialog.close());
                    dialog.addEventListener('click', event => {
                        if (event.target === dialog) dialog.close();
                    });
                })();
            </script>
        @endif
    @elseif($page === 'faq')
        <p class="eyebrow">Help and guidance</p><h1>Frequently asked questions</h1>
        <div class="faq-list">
            <details open><summary>How do I get started?</summary><p>Create an account, verify your contact details and complete the guided profile steps. Your profile is reviewed before it can be discovered.</p></details>
            <details><summary>Can I control who sees my profile?</summary><p>Yes. Once your profile is approved, manage discoverability, public listing and contact sharing from Profile privacy settings.</p></details>
            <details><summary>How do I contact another member?</summary><p>Send an interest to a profile you can view. When an interest is accepted, a conversation can open subject to the member's available plan.</p></details>
            <details><summary>What should I do if something feels wrong?</summary><p>Stop the conversation, do not send money, and use the report form or contact member support. Read our <a href="/safety">safety centre</a>.</p></details>
            <details><summary>How do I update my information?</summary><p>Sign in and use My profile, Partner preferences and Privacy settings to manage the information you have shared.</p></details>
        </div>
    @elseif($page === 'safety')
        <header class="safety-banner"><p class="eyebrow">Your choices matter</p><h1>Safety centre</h1>
        <p>Take time to get to know someone before sharing personal details. Keep early conversations on the platform and never send money to someone you have not met and independently verified.</p>
        </header>
        <div class="safety-grid">
            <article><h2>Protect your information</h2><p>Use a unique password. Share your phone number, address, workplace and financial information only when you feel comfortable. Review the contact-sharing and visibility controls in your profile.</p></article>
            <article><h2>Meet thoughtfully</h2><p>For a first meeting, choose a public place, let someone you trust know your plans and arrange your own transport. Trust your instincts and end contact if you feel pressured.</p></article>
            <article><h2>Report concerns</h2><p>Report impersonation, harassment, inappropriate content or payment requests from a member profile.</p><a href="/support">Contact member support</a></article>
        </div>
        <div class="actions safety-actions"><a class="button" href="/register">Create a profile</a><a class="button button-outline" href="/faq">Read FAQs</a></div>
    @elseif($page === 'privacy-policy')
        <p class="eyebrow">Your information</p><h1>Privacy policy</h1>
        <p>We use the information you submit to operate your account, review profiles, support discovery and provide member services. Profile visibility and contact sharing are controlled separately where available.</p>
        <h2>Information you share</h2><p>Provide only accurate information you are comfortable including in a matrimony profile. Some information is used privately for account security, moderation, support and payment records.</p>
        <h2>Your controls</h2><p>After signing in, use profile privacy settings to manage discoverability, public listings, visit sharing and contact sharing. You can also request help from member support.</p>
        <h2>Security and retention</h2><p>We apply access controls and retain information as needed to provide the service, meet legal obligations and resolve safety concerns. No online service can guarantee absolute security.</p>
        <p>For a privacy question, contact <a href="/support">member support</a>.</p>
    @elseif($page === 'terms')
        <p class="eyebrow">Using the service</p><h1>Terms of use</h1>
        <p>Use the service respectfully and provide information that is accurate to the best of your knowledge. Do not impersonate another person, harass members, request money under false pretences or misuse profile information.</p>
        <h2>Member accounts</h2><p>You are responsible for maintaining the confidentiality of your credentials and for activity performed through your account. Contact support promptly if you suspect unauthorized access.</p>
        <h2>Profiles and moderation</h2><p>Profiles are subject to review. We may restrict content or access when needed to protect members, comply with law or enforce these terms.</p>
        <h2>Member interactions</h2><p>Members make their own decisions about communication and meetings. Use the reporting and blocking controls when needed and follow the guidance in our <a href="/safety">safety centre</a>.</p>
    @else
        <p class="eyebrow">Tamizhan Matrimony</p><h1>{{ $title }}</h1><p>Find thoughtful guidance and support for your matrimony journey.</p>
        <div class="actions"><a class="button" href="/register">Create a profile</a><a class="button button-outline" href="/faq">Frequently asked questions</a></div>
    @endif
</section>
