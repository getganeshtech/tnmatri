@extends('web.layout')

@section('title', ($page === 'city' ? 'Tamil Matrimony in '.$cityName : $title).' | Tamizhan Matrimony')

@php
    $publicDescriptions = [
        'plans' => 'Compare Tamizhan Matrimony membership plans, prices and included features.',
        'faq' => 'Find answers about registration, profile approval, privacy and membership on Tamizhan Matrimony.',
        'safety' => 'Learn how to manage your privacy and report concerns while using Tamizhan Matrimony.',
        'events' => 'Ask for a wedding or event quote for catering, decoration, photography, venues and guest logistics.',
        'terms' => 'Read the terms of use for Tamizhan Matrimony.',
        'privacy-policy' => 'Learn how Tamizhan Matrimony handles member information and privacy choices.',
    ];
    if ($page === 'city' && request()->route('city') !== 'by-city') {
        $publicDescriptions['city'] = 'Explore Tamil matrimony in '.$cityName.' with Tamizhan Matrimony. Browse approved profile previews and create a free profile to connect.';
    }
@endphp
@if(isset($publicDescriptions[$page]))
    @section('description', $publicDescriptions[$page])
    @section('metadata')
        <link rel="canonical" href="{{ rtrim(config('app.url'), '/').'/'.request()->path() }}">
    @endsection
@endif

@section('content')
    @if(in_array($page, ['login', 'register', 'verify', 'password'], true))
        <section class="shell form-page">
            <div class="form-card">
                <p class="eyebrow">A thoughtful way to meet</p>
                <h1>{{ $title }}</h1>
                @if($page === 'login')
                    <p>Sign in to continue to your member account.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'login']) }}">
                        @csrf
                        <input type="hidden" name="next" value="{{ $nextUrl }}">
                        <label>Email address <input type="email" name="email" autocomplete="email" maxlength="190" value="{{ old('email') }}" required></label>
                        <label>Password
                            <span class="password-field">
                                <input type="password" name="password" autocomplete="current-password" maxlength="72" required>
                                <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">
                                    <svg class="password-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="password-eye-slash" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8.1 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 5.8-1.7"/></svg>
                                </button>
                            </span>
                        </label>
                        <button class="button" type="submit">Sign in</button>
                    </form>
                    <p><a href="{{ route('member.forgot') }}">Forgot password?</a></p>
                    <p>New here? <a href="/register">Create a profile</a></p>
                @elseif($page === 'register')
                    <p>Start with your name and contact details. We will verify your account before profile setup.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'register']) }}">
                        @csrf
                        <label>Name <input name="name" autocomplete="name" maxlength="50" value="{{ old('name') }}" required></label>
                        <label>Email address <input type="email" name="email" autocomplete="email" maxlength="190" value="{{ old('email') }}" required></label>
                        <label>Mobile number <input type="tel" name="mobile" autocomplete="tel" maxlength="30" value="{{ old('mobile') }}" required></label>
                        <button class="button" type="submit">Send verification code</button>
                    </form>
                    <p>Already a member? <a href="/login">Sign in</a></p>
                @elseif($page === 'verify')
                    <p>Enter the six-digit code sent to your registered {{ session('matrimony.registration_channel') === 'email' ? 'email' : 'mobile' }}.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'verify-registration']) }}">
                        @csrf
                        <label>Verification code <input name="sms_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label>
                        <button class="button" type="submit">Verify code</button>
                    </form>
                    <p><a href="/register">Request a new code</a></p>
                @else
                    <p class="eyebrow">Contact details verified</p><p>Choose a password with at least 12 characters.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'verify-registration']) }}">
                        @csrf
                        <label>Create password <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                        <label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                        <button class="button" type="submit">Create account</button>
                    </form>
                    <p><a href="/register">Start over</a></p>
                @endif
            </div>
        </section>
    @elseif($isMember)
        @php
            $activeLink = match($page) {
                'profile', 'preferences', 'privacy', 'photos' => '/profile',
                'boosts' => '/my-boosts',
                'shortlist' => '/shortlist',
                'profile-detail', 'report' => '/discover',
                default => '/'.$page,
            };
            $profile = is_array($profile) ? $profile : [];
            $nextStep = max(1, min(8, (int) ($profile['next_step'] ?? 1)));
            $requestedStep = (int) request('step', $nextStep);
            $step = max(1, min($nextStep, min(8, $requestedStep)));
            if (($profile['status'] ?? null) === 'approved' && request()->boolean('edit')) {
                $step = max(1, min(5, (int) request()->query('step', 1)));
            }
            $answer = $profile['answers'][$step] ?? $profile['answers'][(string) $step] ?? [];
            $answer = is_array($answer) ? $answer : [];
        @endphp
        <section class="shell discover">
            <nav aria-label="Member navigation" class="member-nav member-nav-desktop">
                @foreach([
                    ['/dashboard', 'Dashboard'], ['/profile', 'Profile'], ['/matches', 'Matches'], ['/discover', 'Discover'],
                    ['/interests', 'Interests'], ['/shortlist', 'Shortlist'], ['/messages', 'Messages'],
                    ['/profile/visitors', 'Visitors'], ['/billing', 'Billing'], ['/my-boosts', 'My boosts'],
                    ['/support', 'Support'], ['/notifications', 'Notifications'],
                ] as [$href, $label])
                    <a href="{{ $href }}" @if($activeLink === $href) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <details class="member-nav-mobile">
                <summary><span>Member menu</span><span class="member-nav-current">{{ $title }}</span></summary>
                <nav aria-label="Member navigation" class="member-nav">
                    @foreach([
                        ['/dashboard', 'Dashboard'], ['/profile', 'Profile'], ['/matches', 'Matches'], ['/discover', 'Discover'],
                        ['/interests', 'Interests'], ['/shortlist', 'Shortlist'], ['/messages', 'Messages'],
                        ['/profile/visitors', 'Visitors'], ['/billing', 'Billing'], ['/my-boosts', 'My boosts'],
                        ['/support', 'Support'], ['/notifications', 'Notifications'],
                    ] as [$href, $label])
                        <a href="{{ $href }}">{{ $label }}</a>
                    @endforeach
                </nav>
            </details>
            @foreach($apiErrors as $message)<p class="notice" role="alert">{{ $message }}</p>@endforeach
            @if($page === 'dashboard')
                @php
                    $memberName = trim((string) ($profile['display_name'] ?? ''));
                @endphp
                <header class="member-dashboard-greeting">
                    <h1>@if($memberName !== '')Welcome, <span translate="no">{{ $memberName }}</span>@else Welcome to your dashboard @endif</h1>
                </header>
            @elseif($page !== 'profile-detail')
                <p class="eyebrow">Member space</p>
                <h1>{{ $title }}</h1>
            @endif

            @if($page === 'dashboard')
                @php
                    $status = $profile['status'] ?? 'draft';
                    $statusText = [
                        'draft' => 'Complete your profile and submit it for review.',
                        'pending' => 'Your profile is awaiting review. We will notify you when there is an update.',
                        'approved' => 'Your profile is approved. Discover matches and connect at your own pace.',
                        'rejected' => 'Please review your profile details and submit the requested changes.',
                        'deactivated' => 'Your profile is deactivated. Resume it whenever you are ready.',
                        'suspended' => 'Your profile is unavailable. Contact member support for help.',
                    ][$status] ?? 'Continue setting up your profile.';
                @endphp
                @if(!($profile['mobile_verified'] ?? false))
                    <section class="dashboard-mobile-verification" aria-labelledby="dashboard-mobile-title">
                        <span class="dashboard-mobile-verification-icon" aria-hidden="true"><x-heroicon-o-device-phone-mobile /></span>
                        <div class="dashboard-mobile-verification-copy">
                            <h2 id="dashboard-mobile-title">Verify your mobile number</h2>
                            <p>Request a 6-digit SMS code and confirm the phone number on your account.</p>
                        </div>
                        <a class="button dashboard-mobile-verification-action" href="{{ route('member.mobile.verify') }}">
                            Verify now <x-heroicon-o-arrow-right aria-hidden="true" />
                        </a>
                    </section>
                @endif
                <div class="dashboard-stat-grid">
                    <a class="dashboard-stat dashboard-stat-profile" href="/profile">
                        <h2>Profile status</h2>
                        @if($status === 'approved')
                            <span class="dashboard-profile-verification" aria-label="Verified by profile review"><x-heroicon-s-check-badge aria-hidden="true" /> Verified</span>
                        @endif
                        <strong class="dashboard-stat-status" data-status="{{ $status }}">{{ ucfirst($status) }}</strong>
                        <p>View profile</p>
                    </a>
                    <a class="dashboard-stat dashboard-stat-membership" href="/billing">
                        <h2>Membership</h2>
                        <strong>{{ data_get($apiData, 'orders.membership.name', 'Free') }}</strong>
                        <p>{{ data_get($apiData, 'orders.membership.contact_remaining', 0) }} contact credits remaining</p>
                    </a>
                    <a class="dashboard-stat dashboard-stat-notifications" href="/notifications">
                        <h2>Notifications</h2>
                        <strong>{{ count($records['notifications'] ?? []) }}</strong>
                        <p>View updates</p>
                    </a>
                    <a class="dashboard-stat dashboard-stat-visitors" href="/profile/visitors">
                        <h2>Visitors</h2>
                        <strong>{{ data_get($apiData, 'visitors.total', 0) }}</strong>
                        <p>Last 30 days</p>
                    </a>
                    <a class="dashboard-stat dashboard-stat-interests" href="/interests">
                        <h2>Interests received</h2>
                        <strong>{{ data_get($apiData, 'interests.total', 0) }}</strong>
                        <p>Pending and accepted</p>
                    </a>
                </div>
                <div class="dashboard-columns">
                    <section class="dashboard-panel dashboard-next-step">
                        <h2>Next step</h2>
                        <p>{{ $statusText }}</p>
                        @if(in_array($status, ['draft', 'rejected'], true))<a class="button" href="/profile">Continue profile setup</a>@endif
                        @if($status === 'approved')<a class="button" href="/matches">View matches</a>@endif
                        @if($status === 'deactivated')
                            <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'resume']) }}">@csrf<button class="button" type="submit">Resume profile</button></form>
                        @endif
                    </section>
                    <section class="dashboard-panel dashboard-quick-links">
                        <h2>Quick links</h2>
                        <ul class="dashboard-links">
                            <li><a href="/discover">Discover profiles</a></li><li><a href="/matches">View matches</a></li>
                            <li><a href="/support">Contact support</a></li>
                        </ul>
                    </section>
                </div>
                @if($status === 'approved' && !empty($records['matches']))
                    <h2 class="section-heading">Suggested matches</h2>
                    <div class="suggested-match-grid">
                        @foreach(array_slice($records['matches'], 0, 4) as $match)
                            @include('web.profile-card', ['candidate' => $match['profile'] ?? $match, 'isMemberCard' => true, 'isSuggestedMatch' => true])
                        @endforeach
                    </div>
                @endif
            @elseif($page === 'profile')
                <p><a class="button button-outline" href="/astrology">Request astrology report</a></p>
                @if(in_array($profile['status'] ?? 'draft', ['draft', 'rejected'], true))
                    @php
                        $steps = ['Personal details', 'Language and community', 'Location and career', 'Family and lifestyle', 'Birth details', 'Profile visibility', 'Partner preferences', 'Review and submit'];
                    @endphp
                    <div class="profile-layout">
                        <aside class="profile-aside"><h2>Profile setup</h2><ol class="steps">
                            @foreach($steps as $index => $stepName)
                                @php
                                    $stepNumber = $index + 1;
                                @endphp
                                <li @if($step === $stepNumber) aria-current="step" @endif>
                                    @if($stepNumber <= $nextStep)
                                        <a href="/profile?step={{ $stepNumber }}" @if($step === $stepNumber) aria-current="step" @endif>{{ $stepName }}</a>
                                    @else
                                        <span>{{ $stepName }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol></aside>
                        <section class="form-card">
                            <p class="eyebrow">Step {{ $step }} of 8</p><h2>{{ $steps[$step - 1] }}</h2>
                            @include('web.profile-form', compact('step', 'formFields', 'answer'))
                        </section>
                        <aside class="profile-aside"><h2>Your information</h2><p>Only share information you are comfortable including. You can update your privacy choices at any time.</p><a class="text-link" href="/safety">Read safety guidance</a></aside>
                    </div>
                @elseif(($profile['status'] ?? '') === 'approved' && request()->boolean('edit'))
                    @php
                        $sections = ['Personal details', 'Language and community', 'Location and career', 'Family and lifestyle', 'Birth details'];
                        $editing = true;
                    @endphp
                    <div class="profile-layout">
                        <aside class="profile-aside"><h2>Edit my profile</h2><ol class="steps">
                            @foreach($sections as $index => $section)
                                <li><a href="/profile?edit=1&amp;step={{ $index + 1 }}" @if($step === $index + 1) aria-current="step" @endif>{{ $section }}</a></li>
                            @endforeach
                        </ol></aside>
                        <section class="form-card">
                            <h2>{{ $sections[$step - 1] }}</h2>
                            <p>Saving this section sends your updated profile for staff review.</p>
                            @include('web.profile-form', compact('step', 'formFields', 'answer', 'editing'))
                        </section>
                    </div>
                @else
                    <section class="dashboard-panel"><h2>{{ ucfirst($profile['status'] ?? 'Profile') }}</h2><p>Your profile code: <strong>{{ $profile['profile_code'] ?? 'Not assigned yet' }}</strong></p><p>Use the settings below to control your profile and preferences.</p></section>
                    <div class="actions">@if(($profile['status'] ?? '') === 'approved')<a class="button" href="/profile?edit=1&amp;step=1">Edit my profile</a>@endif<a class="button button-outline" href="/profile/preferences">Edit partner preferences</a><a class="button button-outline" href="/profile/photos">Manage photos</a><a class="button button-outline" href="/profile/privacy">Privacy settings</a></div>
                @endif
            @elseif($page === 'preferences')
                @php
                    $preferences = $profile['answers'][7] ?? $profile['answers']['7'] ?? [];
                @endphp
                <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'preferences']) }}">
                    @csrf
                    <p>Choose the preferences that help us suggest compatible profiles.</p>
                    <label>Minimum preferred age <input type="number" name="age_min" min="21" max="120" value="{{ old('age_min', $preferences['age_min'] ?? '') }}"></label>
                    <label>Maximum preferred age <input type="number" name="age_max" min="21" max="120" value="{{ old('age_max', $preferences['age_max'] ?? '') }}"></label>
                    @foreach(['preferred_city' => 'Preferred cities', 'preferred_education' => 'Preferred education', 'preferred_occupation' => 'Preferred occupation', 'preferred_language' => 'Preferred language', 'preferred_diet' => 'Preferred diet'] as $name => $label)
                        @php
                            $choices = match($name) {
                                'preferred_city' => ['Chennai', 'Coimbatore', 'Madurai', 'Salem', 'Tiruchirappalli', 'Tirunelveli'],
                                'preferred_education' => ['Secondary school', 'Higher secondary school', 'Diploma', 'Bachelor’s degree', 'Master’s degree', 'B.E.', 'B.Tech.', 'MBA', 'PhD / Doctorate'],
                                'preferred_occupation' => ['Business owner', 'Doctor', 'Engineer', 'IT professional', 'Software Engineer', 'Teacher', 'Student', 'Homemaker'],
                                'preferred_language' => ['Tamil', 'Telugu', 'Malayalam', 'Kannada', 'Urdu', 'Hindi', 'English'],
                                default => ['vegetarian', 'vegan', 'nonvegetarian'],
                            };
                        @endphp
                        @php
                            $selectedValues = old($name, $preferences[$name] ?? []);
                        @endphp
                        <label>{{ $label }}<select name="{{ $name }}[]" multiple size="4">@foreach($choices as $choice)<option value="{{ $choice }}" @selected(is_array($selectedValues) && in_array($choice, $selectedValues, true))>{{ ucfirst($choice) }}</option>@endforeach</select></label>
                    @endforeach
                    <button class="button" type="submit">Save preferences</button>
                </form>
            @elseif($page === 'privacy')
                <div class="profile-lists">
                    <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'visibility']) }}">@csrf
                        <h2>Profile visibility</h2><label>Show my profile to approved members
                            <select name="discoverable" required><option value="1" @selected($profile['discoverable'] ?? false)>Visible</option><option value="0" @selected(!($profile['discoverable'] ?? false))>Hidden</option></select>
                        </label><button class="button" type="submit">Save visibility</button>
                    </form>
                    <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'contact-sharing']) }}">@csrf
                        <h2>Contact sharing</h2><label>Share my contact details with approved connections
                            <select name="share_email" required><option value="1" @selected($profile['contact_sharing'] ?? false)>Allow</option><option value="0" @selected(!($profile['contact_sharing'] ?? false))>Do not allow</option></select>
                        </label><button class="button" type="submit">Save contact setting</button>
                    </form>
                    <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'search-listing']) }}">@csrf
                        <h2>Public search listing</h2><p>Control whether a limited profile preview appears in public search listings.</p>
                        <label>Listing visibility <select name="enabled"><option value="1" @selected($profile['search_listing_enabled'] ?? false)>Allow</option><option value="0" @selected(!($profile['search_listing_enabled'] ?? false))>Do not allow</option></select></label>
                        <button class="button" type="submit">Save listing setting</button>
                    </form>
                    <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'public-details']) }}">@csrf
                        <h2>Additional public profile details</h2>
                        <label>Share my star, rasi, and selected family background on my public profile preview
                            <select name="enabled" required><option value="0" @selected(!($profile['public_details_enabled'] ?? false))>Do not share</option><option value="1" @selected($profile['public_details_enabled'] ?? false)>Share</option></select>
                        </label>
                        <label>Share my caste or community on my public profile preview
                            <select name="share_community" required><option value="0" @selected(!($profile['public_community_enabled'] ?? false))>Do not share</option><option value="1" @selected($profile['public_community_enabled'] ?? false)>Share</option></select>
                        </label>
                        <button class="button" type="submit">Save public details setting</button>
                    </form>
                    <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'visitor-settings']) }}">@csrf
                        <h2>Visitor history</h2><label>Show my visits to other members <select name="share_visits"><option value="1">Allow</option><option value="0">Do not allow</option></select></label>
                        <button class="button" type="submit">Save visitor setting</button>
                    </form>
                </div>
                <section class="dashboard-panel"><h2>Blocked profiles</h2>
                    @forelse($records['blocks'] ?? [] as $blocked)
                        <p>{{ $blocked['profile_code'] ?? 'Profile' }} <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'unblock']) }}">@csrf @method('DELETE')<input type="hidden" name="profile_id" value="{{ $blocked['id'] ?? '' }}"><button class="button button-outline button-small" type="submit">Unblock</button></form></p>
                    @empty<p>No blocked profiles.</p>@endforelse
                </section>
                <section class="dashboard-panel"><h2>Account controls</h2><p>Deactivating your profile hides it from discovery until you resume it.</p><form method="post" action="{{ route('web.action', ['action' => 'deactivate']) }}">@csrf<button class="button button-outline" type="submit">Deactivate profile</button></form></section>
            @elseif($page === 'photos')
                <div class="profile-lists member-photo-manager">
                    @php
                        $photoSlots = max(0, \App\Modules\Profile\Photos::MAX_PHOTOS - count($records['photos'] ?? []));
                    @endphp
                    <section class="form-card member-photo-uploader">
                        <div class="member-photo-heading">
                            <h2>Add profile photos</h2>
                            <span class="member-photo-slots"><span data-photo-slots>{{ $photoSlots }}</span> of {{ \App\Modules\Profile\Photos::MAX_PHOTOS }} slots open</span>
                        </div>
                        @if($photoSlots)
                        <form class="form-stack" method="post" enctype="multipart/form-data" data-photo-upload="{{ $photoSlots }}" action="{{ route('web.action', ['action' => 'photo-upload']) }}">@csrf
                            <label class="member-photo-picker">
                                <x-heroicon-o-photo aria-hidden="true" />
                                <strong>Choose one or more photos</strong>
                                <small>JPG, PNG or WebP · up to 4 MB each</small>
                                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required>
                            </label>
                            <div class="member-photo-queue" data-upload-results></div>
                            <label>Visibility for these photos <select name="visibility" required><option value="owner">Only me</option><option value="members">Approved members</option></select></label>
                            <button class="button" type="submit">Upload selected photos</button>
                            <p data-upload-status role="status"></p>
                        </form>
                        <script src="{{ asset('js/member-upload.js') }}?v=gallery-2" defer></script>
                        @endif
                    </section>
                    <section class="dashboard-panel member-photo-gallery" data-photo-gallery><h2>Your gallery</h2>
                        <p>Choose a photo shared with approved members as your primary photo. Pending photos appear on your profile after approval.</p>
                        <div class="member-photo-grid">
                        @forelse($records['photos'] ?? [] as $photo)
                            <article class="photo-row">
                                <img class="candidate-photo" src="{{ route('member.photo', ['photo' => $photo['public_id']]) }}" alt="Your profile photo" loading="lazy">
                                <p>{{ ucfirst($photo['status'] ?? 'private') }} · {{ ($photo['visibility'] ?? 'owner') === 'members' ? 'Members' : 'Only me' }}</p>
                                @if($photo['is_primary'] ?? false)
                                    <p><strong>Primary photo</strong></p>
                                @elseif(($photo['visibility'] ?? null) === 'members' && in_array($photo['status'] ?? null, ['approved', 'pending'], true))
                                    <form method="post" action="{{ route('web.action', ['action' => 'photo-primary']) }}">@csrf<input type="hidden" name="photo_id" value="{{ $photo['public_id'] }}"><button class="button button-outline button-small" type="submit">Make primary</button></form>
                                @endif
                                <form method="post" action="{{ route('web.action', ['action' => 'photo-remove']) }}">@csrf @method('DELETE')<input type="hidden" name="photo_id" value="{{ $photo['public_id'] }}"><button class="button button-outline button-small" type="submit">Remove</button></form>
                            </article>
                        @empty<p>No photos uploaded yet.</p>@endforelse
                        </div>
                    </section>
                </div>
            @elseif(in_array($page, ['discover', 'matches', 'city'], true))
                @if($page === 'discover')
                    @if($own = data_get($apiData, 'results.own_profile'))
                        <section class="discover-own-profile" aria-labelledby="discover-own-title">
                            @if(!empty($own['photo']))
                                <img src="{{ route('member.photo', ['photo' => $own['photo']]) }}" alt="" class="discover-own-avatar">
                            @else
                                <span class="discover-own-avatar" aria-hidden="true">{{ mb_substr($own['name'] ?: 'M', 0, 1) }}</span>
                            @endif
                            <div>
                                <h2 id="discover-own-title">Your profile</h2>
                                @if($own['name'])<strong translate="no">{{ $own['name'] }}</strong>@endif
                                @if($own['profile_code'])<p translate="no">{{ $own['profile_code'] }}</p>@endif
                            </div>
                            <a class="button button-outline button-small" href="/profile">View or edit my profile</a>
                        </section>
                    @endif
                    <section class="discover-filter-panel" aria-labelledby="discover-filters-title">
                        <h2 id="discover-filters-title"><x-heroicon-o-adjustments-horizontal aria-hidden="true" /> Filter profiles</h2>
                        <form class="filters discover-filters" id="discover-filter-form" method="get" action="/discover" aria-labelledby="discover-filters-title">
                            <label>City <input name="city" value="{{ request('city') }}" maxlength="80"></label>
                            <label>Minimum age <input type="number" name="age_min" min="21" max="120" value="{{ request('age_min') }}"></label>
                            <label>Maximum age <input type="number" name="age_max" min="21" max="120" value="{{ request('age_max') }}"></label>
                            <label>Mother tongue <input name="mother_tongue" value="{{ request('mother_tongue') }}" maxlength="60"></label>
                            <label>Education <input name="education" value="{{ request('education') }}" maxlength="100"></label>
                        </form>
                        <div class="discover-filter-actions">
                            <button class="button button-small" type="submit" form="discover-filter-form">Search profiles</button>
                            <form method="post" action="{{ route('web.action', ['action' => 'saved-search']) }}">
                                @csrf
                                <input type="hidden" name="label" value="My profile search">
                                @foreach(request()->only(['city', 'age_min', 'age_max', 'mother_tongue', 'education']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                                <button class="button button-outline button-small" type="submit">Save this search</button>
                            </form>
                        </div>
                    </section>
                @endif
                @if($page === 'city')
                    <p>Explore a limited preview for {{ $cityName }}. Sign in to view full profiles and connect.</p>
                    @php
                        $cityProfiles = $apiData['profiles']['data'] ?? [];
                    @endphp
                    @foreach(['men' => 'Grooms', 'women' => 'Brides'] as $group => $label)
                        @if(!empty($cityProfiles[$group]))<h2 class="section-heading">{{ $label }}</h2><div class="result-grid">
                            @foreach(array_slice($cityProfiles[$group], 0, 8) as $candidate)@include('web.profile-card', ['candidate' => $candidate, 'isMemberCard' => false])@endforeach
                        </div>@endif
                    @endforeach
                @else
                    @php
                        $candidateRows = $records['results'] ?? [];
                    @endphp
                    @if($page === 'matches')<p>Suggested profiles are based on your profile and preferences. <a href="/discover">Adjust your search</a>.</p>@endif
                    @if($candidateRows)
                        <div class="result-grid profile-results">
                            @foreach($candidateRows as $candidate)
                                @include('web.profile-card', ['candidate' => $candidate['profile'] ?? $candidate, 'isMemberCard' => true, 'isPreviewLayout' => true])
                            @endforeach
                        </div>
                    @else
                        <p class="empty">No profiles are available for this search yet. Try adjusting your filters or check back later.</p>
                    @endif
                @endif
            @elseif($page === 'profile-detail')
                @include('web.member-profile-detail')
            @elseif($page === 'report')
                <section class="report-card form-card">
                    <div class="report-card-intro">
                        <x-heroicon-o-shield-check aria-hidden="true" />
                        <div><h2>Confidential report</h2><p>Tell our safety team what happened. Your report is confidential.</p></div>
                    </div>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'report']) }}">
                        @csrf
                        <input type="hidden" name="profile_id" value="{{ $itemId }}">
                        <label>Reason
                            <select name="reason" required>
                                <option value="">Choose a reason</option>
                                @foreach(['impersonation' => 'Impersonation', 'harassment' => 'Harassment', 'payment_request' => 'Payment request', 'inappropriate_content' => 'Inappropriate content', 'other' => 'Other'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Details (optional) <textarea name="details" maxlength="1500" rows="5">{{ old('details') }}</textarea></label>
                        <div class="report-card-actions">
                            <button class="button" type="submit">Submit report</button>
                            <a class="text-link" href="{{ url('/profiles/'.$itemId) }}">Back to profile</a>
                        </div>
                    </form>
                </section>
            @elseif($page === 'interests')
                @forelse($records['interests'] ?? [] as $interest)
                    <article class="candidate"><h2>{{ $interest['profile']['name'] ?? 'Member' }}</h2><p>{{ ucfirst($interest['direction'] ?? 'interest') }} · {{ ucfirst($interest['status'] ?? 'pending') }}</p>
                        @if(($interest['status'] ?? '') === 'pending')
                            <div class="profile-actions">
                                @foreach(['accepted' => 'Accept', 'declined' => 'Decline'] as $decision => $label)
                                    <form method="post" action="{{ route('web.action', ['action' => 'interest-decision']) }}">@csrf @method('PATCH')<input type="hidden" name="interest_id" value="{{ $interest['id'] }}"><input type="hidden" name="decision" value="{{ $decision }}"><button class="button button-small" type="submit">{{ $label }}</button></form>
                                @endforeach
                            </div>
                        @endif
                        @if(!empty($interest['conversation']))<a class="button conversation-open-button" href="/messages/{{ $interest['conversation'] }}"><span>Open conversation</span><span aria-hidden="true">→</span></a>@endif
                    </article>
                @empty<p class="empty">You do not have any interests yet.</p>@endforelse
            @elseif($page === 'shortlist')
                <div class="result-grid">
                    @forelse($records['shortlist'] ?? [] as $candidate)
                        <div>@include('web.profile-card', ['candidate' => $candidate, 'isMemberCard' => true])
                            <form method="post" action="{{ route('web.action', ['action' => 'shortlist-remove']) }}">@csrf @method('DELETE')<input type="hidden" name="profile_id" value="{{ $candidate['id'] }}"><button class="button button-outline button-small" type="submit">Remove</button></form>
                        </div>
                    @empty<p class="empty">Your shortlist is empty. Save profiles you would like to revisit.</p>@endforelse
                </div>
            @elseif($page === 'messages')
                @if(isset($apiData['thread']))
                    <section class="thread">
                        <p><a href="/messages">← All conversations</a></p>
                        <h2>Conversation with {{ $apiData['thread']['profile']['name'] ?? 'member' }}</h2>
                        <ol class="chat-log">
                            @forelse($apiData['thread']['messages'] ?? [] as $message)
                                <li class="{{ !empty($message['mine']) ? 'chat-mine' : '' }}"><strong>{{ !empty($message['mine']) ? 'You' : ($apiData['thread']['profile']['name'] ?? 'Member') }}</strong><p>{{ $message['body'] }}</p></li>
                            @empty<li>No messages yet. Start with a respectful introduction.</li>@endforelse
                        </ol>
                        <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'conversation-message']) }}">@csrf
                            <input type="hidden" name="conversation_id" value="{{ $itemId }}"><label>Message <textarea name="body" maxlength="2000" rows="3" required></textarea></label>
                            <button class="button" type="submit">Send message</button>
                        </form>
                    </section>
                @else
                    <div class="conversation-list">
                        @forelse($records['conversations'] ?? [] as $conversation)
                            <a href="/messages/{{ $conversation['id'] }}"><span><strong>{{ $conversation['profile']['name'] ?? 'Member' }}</strong><br><small>{{ $conversation['profile']['profile_code'] ?? '' }}</small></span><span>{{ $conversation['unread'] ?? 0 }} unread</span></a>
                        @empty<p class="empty">Conversations become available after an interest is accepted.</p>@endforelse
                    </div>
                @endif
            @elseif($page === 'notifications')
                <form class="inline-form" method="post" action="{{ route('member.verify.resend') }}">
                    @csrf
                    <button class="button button-outline button-small" type="submit">Resend email verification</button>
                </form>
                @if($records['notifications'] ?? [])
                    <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'notification-read-all']) }}">@csrf<button class="button button-outline button-small" type="submit">Mark all as read</button></form>
                    @foreach($records['notifications'] as $notification)<article class="dashboard-panel"><p>{{ ucwords(str_replace('_', ' ', $notification['kind'] ?? 'Update')) }}</p><small>{{ $notification['created_at'] ?? '' }}</small></article>@endforeach
                @else<p class="empty">You are all caught up. New account updates will appear here.</p>@endif
            @elseif($page === 'visitors')
                @forelse($records['visitors'] ?? [] as $visitor)
                    @include('web.profile-card', ['candidate' => $visitor, 'isMemberCard' => true])
                @empty<p class="empty">No profile visitors to show.</p>@endforelse
            @elseif($page === 'billing' || $page === 'boosts')
                @php
                    $products = $page === 'billing'
                        ? ($records['plans'] ?? data_get($apiData, 'plans.data', []))
                        : ($records['packages'] ?? data_get($apiData, 'packages.data', []));
                    $paymentKind = $page === 'billing' ? 'membership' : 'boost';
                    $cashfreeOrder = request()->query('cashfree_order');
                    $canOrder = data_get($apiData, 'orders.can_order');
                    $phonePeQr = $canOrder && data_get($apiData, 'orders.phonepe_qr_enabled');
                    $transferInstructions = data_get($apiData, 'orders.transfer_instructions');
                    $membership = data_get($apiData, 'orders.membership');
                    $hasUpgrade = $page === 'billing' && $membership && $canOrder
                        && ($phonePeQr || filled($transferInstructions) || data_get($apiData, 'orders.cashfree_enabled'))
                        && collect($products)->contains(fn ($plan) => ($plan['available'] ?? true)
                            && ($plan['amount_minor'] ?? 0) > $membership['amount_minor']);
                    $formatExpiry = fn ($date) => \Carbon\CarbonImmutable::parse($date)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST';
                @endphp
                @if($page === 'billing' && is_string($cashfreeOrder) && \Illuminate\Support\Str::isUlid($cashfreeOrder))
                    <section class="dashboard-panel">
                        <h2>Check payment status</h2>
                        <form method="post" action="{{ route('web.action', ['action' => 'cashfree-confirm']) }}">
                            @csrf
                            <input type="hidden" name="order" value="{{ $cashfreeOrder }}">
                            <button class="button" type="submit">Check payment status</button>
                        </form>
                    </section>
                @endif
                @if($page === 'billing' && $membership)
                    <section class="billing-membership" aria-label="Current membership">
                        <div><p>Current membership</p><h2>{{ $membership['name'] }}</h2></div>
                        @if($hasUpgrade)<a class="button button-small" href="#membership-plans">Upgrade membership</a>@endif
                        <dl>
                            <div><dt>Contact credits remaining</dt><dd>{{ $membership['contact_remaining'] }}</dd></div>
                            <div><dt>Boost credits remaining</dt><dd>{{ $membership['boost_remaining'] }}</dd></div>
                            @if(!empty($membership['ends_at']))<div><dt>Expires</dt><dd>{{ $formatExpiry($membership['ends_at']) }}</dd></div>@endif
                        </dl>
                        @if($hasUpgrade)<p class="billing-upgrade-note">Unused membership time, contact credits, and boost credits carry forward when your upgrade is verified before this plan expires.</p>@endif
                    </section>
                @endif
                @if($page === 'boosts')
                    <section class="dashboard-panel"><h2>Your boosts</h2>
                        @forelse($records['boosts'] ?? [] as $boost)
                            <p>{{ $boost['name'] ?? 'Profile boost' }} · {{ ucfirst($boost['state'] ?? 'available') }}</p>
                            @if(($boost['state'] ?? null) === 'available')
                                <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'boost-schedule']) }}">
                                    @csrf
                                    <input type="hidden" name="boost_id" value="{{ $boost['id'] }}">
                                    <label>Start time (IST, optional) <input type="datetime-local" name="start_ist"></label>
                                    <button class="button button-small" type="submit">Activate or schedule boost</button>
                                </form>
                            @endif
                        @empty<p>No boosts on your account yet.</p>@endforelse
                    </section>
                @endif
                @if(is_array($products) && $products)
                    <div class="plans-grid" @if($page === 'billing') id="membership-plans" @endif>
                        @foreach($products as $product)
                            @php
                                $slug = $product['slug'] ?? $product['product_slug'] ?? '';
                                $paidProduct = ($product['amount_minor'] ?? 0) > 0;
                                $available = $product['available'] ?? true;
                                $isUpgrade = $hasUpgrade && $available && ($product['amount_minor'] ?? 0) > $membership['amount_minor'];
                                $retryId = old('kind') === $paymentKind && old('product') === $slug ? old('client_id') : null;
                            @endphp
                            <article class="plan-card"><div class="plan-heading"><h2>{{ $product['name'] ?? $product['label'] ?? 'Membership option' }}</h2><p>{{ isset($product['amount_minor']) ? '₹'.number_format($product['amount_minor'] / 100, 0) : ($product['price_rupees'] ?? $product['price'] ?? '') }}</p></div>
                                <dl class="plan-details">
                                    @if($page === 'billing')
                                        @include('web.membership-duration', ['hours' => $product['duration_hours'] ?? null])
                                    @endif
                                    @foreach($product as $key => $value)
                                        @continue($page === 'billing' && $key === 'duration_hours')
                                        @if(is_scalar($value) && !in_array($key, ['name', 'label', 'price', 'price_rupees', 'slug', 'product_slug', 'amount_minor', 'available'], true))
                                            <div><dt>{{ ucwords(str_replace('_', ' ', $key)) }}</dt><dd @class(['boost-description' => $page === 'boosts' && $key === 'description'])>{{ $value }}</dd></div>
                                        @endif
                                    @endforeach
                                </dl>
                                @if($paidProduct && $available && $canOrder && data_get($apiData, 'orders.cashfree_enabled'))
                                    <form class="plan-action form-stack" method="post" action="{{ route('web.action', ['action' => 'cashfree-checkout']) }}">
                                        @csrf
                                        <input type="hidden" name="kind" value="{{ $paymentKind }}">
                                        <input type="hidden" name="product" value="{{ $slug }}">
                                        <input type="hidden" name="client_id" value="{{ is_string($retryId) && \Illuminate\Support\Str::isUuid($retryId) ? $retryId : \Illuminate\Support\Str::uuid() }}">
                                        <label>Mobile number <input name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" pattern="[6-9][0-9]{9}" maxlength="10" required></label>
                                        <button class="button" type="submit">{{ $isUpgrade ? 'Upgrade with Cashfree' : 'Pay with Cashfree' }}</button>
                                    </form>
                                @endif
                                @if($paidProduct && $available && $phonePeQr)
                                    <a class="button button-outline plan-action" href="{{ route('web.payment.upi', ['kind' => $paymentKind, 'product' => $slug]) }}">{{ $isUpgrade ? 'Upgrade · Pay by UPI' : 'Choose package · Pay by UPI' }}</a>
                                @elseif($paidProduct && $available && $canOrder && filled($transferInstructions))
                                    <form class="plan-action form-stack" method="post" action="{{ route('web.action', ['action' => 'offline-order']) }}">@csrf
                                        <input type="hidden" name="kind" value="{{ $paymentKind }}">
                                        <input type="hidden" name="product" value="{{ $slug }}">
                                        <label>Transaction reference <input name="reference" minlength="6" maxlength="80" required></label>
                                        <button class="button" type="submit">{{ $isUpgrade ? 'Submit upgrade payment' : 'Submit payment for review' }}</button>
                                    </form>
                                @elseif(! $available)
                                    <p class="plan-action">Currently unavailable</p>
                                @elseif($paidProduct && ! $canOrder)
                                    <p class="plan-action">Available after profile approval.</p>
                                @elseif($paidProduct && ! data_get($apiData, 'orders.cashfree_enabled'))
                                    <p class="plan-action">Payment instructions are not configured. <a href="/support">Contact support</a>.</p>
                                @elseif(! $paidProduct)
                                    <p class="plan-action">Included at no charge</p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @else<p class="empty">No options are currently available.</p>@endif
                @if(data_get($apiData, 'orders.transfer_instructions'))
                    <section class="billing-section"><h2>Payment instructions</h2><p class="transfer-details">{{ data_get($apiData, 'orders.transfer_instructions') }}</p><p>After you pay, submit the transaction reference with the option above. Activation follows payment review.</p></section>
                @endif
                @if($page === 'billing')
                    <section class="billing-section billing-panel billing-recent" aria-labelledby="billing-recent-title">
                        <h2 id="billing-recent-title">Recent orders</h2>
                        <ul class="billing-orders">
                            @forelse(data_get($apiData, 'orders.orders', []) as $order)
                                <li>
                                    <div class="billing-order-main">
                                        <h3>{{ $order['product_name'] ?? $order['product_slug'] }}</h3>
                                        <span class="billing-order-status" data-status="{{ $order['status'] }}">{{ ucfirst($order['status']) }}</span>
                                    </div>
                                    <div class="billing-order-meta">
                                        <p>{{ ucfirst($order['kind']) }} · ₹{{ number_format($order['amount_minor'] / 100, $order['amount_minor'] % 100 ? 2 : 0) }}</p>
                                        @if(!empty($order['package_expires_at']))
                                            <p class="billing-order-expiry">Expiry · {{ $formatExpiry($order['package_expires_at']) }}</p>
                                        @elseif($order['status'] === 'paid' && $order['kind'] === 'boost')
                                            <p>Expiry set when boost is scheduled</p>
                                        @endif
                                    </div>
                                </li>
                            @empty
                                <li><p>No orders yet.</p></li>
                            @endforelse
                        </ul>
                    </section>
                @endif
            @elseif($page === 'support')
                @include('web.support-chat', ['guest' => false, 'tickets' => $records['tickets'] ?? []])
            @elseif($page === 'assisted')
                <section class="dashboard-panel"><h2>Personal matchmaking support</h2><p>Ask our relationship team to help you with profile guidance and curated introductions. You control your consent and can withdraw at any time.</p>
                    @if(data_get($apiData, 'assisted.consented'))
                        <p>Status: {{ ucfirst(data_get($apiData, 'assisted.status', 'active')) }}</p><form method="post" action="{{ route('web.action', ['action' => 'assisted-withdraw']) }}">@csrf @method('DELETE')<button class="button button-outline" type="submit">Withdraw consent</button></form>
                    @else<form method="post" action="{{ route('web.action', ['action' => 'assisted-request']) }}">@csrf<label class="check"><input type="checkbox" name="consent" value="1" required> I consent to the relationship team using my profile to provide matchmaking assistance.</label><button class="button" type="submit">Request assistance</button></form>@endif
                </section>
                <div class="result-grid">@foreach($records['assisted'] ?? [] as $candidate)@include('web.profile-card', ['candidate' => $candidate, 'isMemberCard' => true])@endforeach</div>
            @endif
        </section>
    @else
        @include('web.public-page')
    @endif
@endsection
