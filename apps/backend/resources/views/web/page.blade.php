@extends('web.layout')

@section('title', $title.' | Tamizhan Matrimony')

@section('content')
    @if(in_array($page, ['login', 'register', 'verify', 'password'], true))
        <section class="shell form-page">
            <div class="form-card">
                <p class="eyebrow">A thoughtful way to meet</p>
                <h1>{{ $title }}</h1>
                @if(session('error'))<p class="notice" role="alert">{{ session('error') }}</p>@endif
                @if(session('success'))<p class="success" role="status">{{ session('success') }}</p>@endif
                @if($page === 'login')
                    <p>Sign in to continue to your member account.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'login']) }}">
                        @csrf
                        <input type="hidden" name="next" value="{{ $nextUrl }}">
                        <label>Email address <input type="email" name="email" autocomplete="email" maxlength="190" value="{{ old('email') }}" required></label>
                        <label>Password <input type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
                        <button class="button" type="submit">Sign in</button>
                    </form>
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
            $step = max(1, min(8, (int) ($profile['next_step'] ?? 1)));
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
            <p class="eyebrow">Member space</p>
            <h1>{{ $title }}</h1>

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
                <div class="dashboard-stat-grid">
                    <a class="dashboard-stat" href="/profile"><h2>Profile status</h2><strong class="dashboard-stat-status">{{ ucfirst($status) }}</strong><p>{{ $statusText }}</p></a>
                    <a class="dashboard-stat" href="/billing"><h2>Membership</h2><strong>{{ data_get($apiData, 'orders.membership.name', 'Free') }}</strong><p>{{ data_get($apiData, 'orders.membership.contact_remaining', 0) }} contact credits remaining</p></a>
                    <a class="dashboard-stat" href="/notifications"><h2>Notifications</h2><strong>{{ count($records['notifications'] ?? []) }}</strong><p>Updates about your account and interests</p></a>
                </div>
                <div class="dashboard-columns">
                    <section class="dashboard-panel">
                        <h2>Next step</h2>
                        <p>{{ $statusText }}</p>
                        @if(in_array($status, ['draft', 'rejected'], true))<a class="button" href="/profile">Continue profile setup</a>@endif
                        @if($status === 'deactivated')
                            <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'resume']) }}">@csrf<button class="button" type="submit">Resume profile</button></form>
                        @endif
                    </section>
                    <section class="dashboard-panel">
                        <h2>Quick links</h2>
                        <ul class="dashboard-links">
                            <li><a href="/discover">Discover profiles</a></li><li><a href="/matches">View matches</a></li>
                            <li><a href="/profile/privacy">Manage privacy</a></li><li><a href="/support">Contact support</a></li>
                        </ul>
                    </section>
                </div>
                @if($status === 'approved' && !empty($records['matches']))
                    <h2 class="section-heading">Suggested matches</h2>
                    <div class="result-grid">
                        @foreach(array_slice($records['matches'], 0, 4) as $match)
                            @include('web.profile-card', ['candidate' => $match['profile'] ?? $match, 'isMemberCard' => true])
                        @endforeach
                    </div>
                @endif
            @elseif($page === 'profile')
                @if(in_array($profile['status'] ?? 'draft', ['draft', 'rejected'], true))
                    @php
                        $steps = ['Personal details', 'Language and community', 'Location and career', 'Family and lifestyle', 'Birth details', 'Profile visibility', 'Partner preferences', 'Review and submit'];
                    @endphp
                    <div class="profile-layout">
                        <aside class="profile-aside"><h2>Profile setup</h2><ol class="steps">
                            @foreach($steps as $index => $stepName)<li @if($step === $index + 1) aria-current="step" @endif>{{ $stepName }}</li>@endforeach
                        </ol></aside>
                        <section class="form-card">
                            <p class="eyebrow">Step {{ $step }} of 8</p><h2>{{ $steps[$step - 1] }}</h2>
                            <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'profile-step']) }}">
                                @csrf<input type="hidden" name="step" value="{{ $step }}">
                                @foreach($formFields as $field)
                                    @php
                                        $fieldValue = old($field['name'], $answer[$field['name']] ?? '');
                                    @endphp
                                    @if($field['type'] === 'textarea')
                                        <label>{{ $field['label'] }}<textarea name="{{ $field['name'] }}" rows="3" maxlength="500">{{ $fieldValue }}</textarea></label>
                                    @elseif($field['type'] === 'select')
                                        <label>{{ $field['label'] }}<select name="{{ $field['name'] }}" @if($field['required'] ?? false) required @endif><option value="">Choose one</option>@foreach($field['options'] as $value => $label)<option value="{{ $value }}" @selected((string) $fieldValue === (string) $value)>{{ $label }}</option>@endforeach</select></label>
                                    @elseif($field['type'] === 'multi')
                                        @php
                                            $selectedValues = is_array($fieldValue) ? $fieldValue : [];
                                        @endphp
                                        <label>{{ $field['label'] }}<select name="{{ $field['name'] }}[]" multiple size="5">@foreach($field['options'] as $value => $label)<option value="{{ $value }}" @selected(in_array($value, $selectedValues, true))>{{ $label }}</option>@endforeach</select></label>
                                    @elseif($field['type'] === 'checkbox')
                                        <label class="check"><input type="checkbox" name="{{ $field['name'] }}" value="1" required @checked($fieldValue)> {{ $field['label'] }}</label>
                                    @else
                                        <label>{{ $field['label'] }}<input type="{{ $field['type'] }}" name="{{ $field['name'] }}" value="{{ $fieldValue }}" @if($field['required'] ?? false) required @endif @if(isset($field['min'])) min="{{ $field['min'] }}" @endif @if(isset($field['max'])) max="{{ $field['max'] }}" @endif></label>
                                    @endif
                                @endforeach
                                <button class="button" type="submit">{{ $step === 8 ? 'Submit profile for review' : 'Save and continue' }}</button>
                            </form>
                        </section>
                        <aside class="profile-aside"><h2>Your information</h2><p>Only share information you are comfortable including. You can update your privacy choices at any time.</p><a class="text-link" href="/safety">Read safety guidance</a></aside>
                    </div>
                @else
                    <section class="dashboard-panel"><h2>{{ ucfirst($profile['status'] ?? 'Profile') }}</h2><p>Your profile code: <strong>{{ $profile['profile_code'] ?? 'Not assigned yet' }}</strong></p><p>Use the settings below to control your profile and preferences.</p></section>
                    <div class="actions"><a class="button" href="/profile/preferences">Edit partner preferences</a><a class="button button-outline" href="/profile/photos">Manage photos</a><a class="button button-outline" href="/profile/privacy">Privacy settings</a></div>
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
                <div class="profile-lists">
                    <section class="form-card"><h2>Add a profile photo</h2><p>Upload a JPG, PNG or WebP image up to 4 MB. Member-visible photos are reviewed before sharing.</p>
                        <form class="form-stack" method="post" enctype="multipart/form-data" action="{{ route('web.action', ['action' => 'photo-upload']) }}">@csrf
                            <label>Photo <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
                            <label>Visibility <select name="visibility" required><option value="owner">Only me</option><option value="members">Approved members</option></select></label>
                            <button class="button" type="submit">Upload photo</button>
                        </form>
                    </section>
                    <section class="dashboard-panel"><h2>Your gallery</h2>
                        @forelse($records['photos'] ?? [] as $photo)
                            <article class="photo-row">
                                <img class="candidate-photo" src="{{ route('member.photo', ['photo' => $photo['public_id']]) }}" alt="Your profile photo" loading="lazy">
                                <p>{{ ucfirst($photo['status'] ?? 'private') }} · {{ ucfirst($photo['visibility'] ?? 'owner') }}</p>
                                <form method="post" action="{{ route('web.action', ['action' => 'photo-remove']) }}">@csrf @method('DELETE')<input type="hidden" name="photo_id" value="{{ $photo['public_id'] }}"><button class="button button-outline button-small" type="submit">Remove</button></form>
                            </article>
                        @empty<p>No photos uploaded yet.</p>@endforelse
                    </section>
                </div>
            @elseif(in_array($page, ['discover', 'matches', 'city'], true))
                @if($page === 'discover')
                    <form class="filters" method="get" action="/discover" aria-label="Filter profiles">
                        <label>City <input name="city" value="{{ request('city') }}" maxlength="80"></label>
                        <label>Minimum age <input type="number" name="age_min" min="21" max="120" value="{{ request('age_min') }}"></label>
                        <label>Maximum age <input type="number" name="age_max" min="21" max="120" value="{{ request('age_max') }}"></label>
                        <label>Mother tongue <input name="mother_tongue" value="{{ request('mother_tongue') }}" maxlength="60"></label>
                        <label>Education <input name="education" value="{{ request('education') }}" maxlength="100"></label>
                        <button class="button" type="submit">Search profiles</button>
                    </form>
                    <form class="inline-form" method="post" action="{{ route('web.action', ['action' => 'saved-search']) }}">@csrf
                        <input type="hidden" name="label" value="My profile search">
                        @foreach(request()->only(['city', 'age_min', 'age_max', 'mother_tongue', 'education']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                        <button class="button button-outline button-small" type="submit">Save this search</button>
                    </form>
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
                        <div class="result-grid">
                            @foreach($candidateRows as $candidate)
                                @include('web.profile-card', ['candidate' => $candidate['profile'] ?? $candidate, 'isMemberCard' => true])
                            @endforeach
                        </div>
                    @else
                        <p class="empty">No profiles are available for this search yet. Try adjusting your filters or check back later.</p>
                    @endif
                @endif
            @elseif($page === 'profile-detail')
                @php
                    $detail = $profile['detail'] ?? [];
                @endphp
                <section class="profile-header-card">
                    <p class="eyebrow">{{ $profile['profile_code'] ?? 'Member profile' }}</p>
                    <h2>{{ $profile['name'] ?? 'Member' }}</h2>
                    <p>{{ $profile['age'] ?? '' }} {{ isset($profile['age']) ? 'years · ' : '' }}{{ $profile['city'] ?? '' }}</p>
                    <p>{{ $profile['education'] ?? '' }} {{ $profile['occupation'] ?? '' }}</p>
                    <div class="profile-actions">
                        <form method="post" action="{{ route('web.action', ['action' => 'interest']) }}">@csrf<input type="hidden" name="profile_id" value="{{ $profile['id'] ?? $itemId }}"><button class="button" type="submit">Send interest</button></form>
                        <form method="post" action="{{ route('web.action', ['action' => 'shortlist-add']) }}">@csrf<input type="hidden" name="profile_id" value="{{ $profile['id'] ?? $itemId }}"><button class="button button-outline" type="submit">Add to shortlist</button></form>
                        <a class="text-link" href="/report/{{ $profile['id'] ?? $itemId }}">Report profile</a>
                    </div>
                </section>
                @foreach($detail as $section => $fields)
                    @if(is_array($fields) && $fields)<section class="dashboard-panel"><h2>{{ ucfirst($section) }}</h2><dl class="review">
                        @foreach($fields as $label => $value)@if(is_scalar($value) && filled($value))<dt>{{ ucwords(str_replace('_', ' ', $label)) }}</dt><dd>{{ $value }}</dd>@endif @endforeach
                    </dl></section>@endif
                @endforeach
            @elseif($page === 'report')
                <section class="form-card"><p>Use this form to report impersonation, harassment, payment requests or other concerns. Reports are confidential.</p>
                    <form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'report']) }}">@csrf
                        <input type="hidden" name="profile_id" value="{{ $itemId }}">
                        <label>Reason <select name="reason" required><option value="">Choose a reason</option><option value="impersonation">Impersonation</option><option value="harassment">Harassment</option><option value="payment_request">Payment request</option><option value="inappropriate_content">Inappropriate content</option><option value="other">Other</option></select></label>
                        <label>Details <textarea name="details" maxlength="1500" rows="5"></textarea></label><button class="button" type="submit">Submit report</button>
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
                        @if(!empty($interest['conversation']))<a class="text-link" href="/messages/{{ $interest['conversation'] }}">Open conversation</a>@endif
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
                @endphp
                @if($page === 'billing' && data_get($apiData, 'orders.membership'))
                    <section class="dashboard-panel"><h2>Current membership</h2><p>{{ data_get($apiData, 'orders.membership.name') }}</p><p>{{ data_get($apiData, 'orders.membership.contact_remaining') }} contact credits remaining</p></section>
                @endif
                @if($page === 'boosts')
                    <section class="dashboard-panel"><h2>Your boosts</h2>
                        @forelse($records['boosts'] ?? [] as $boost)
                            <p>{{ $boost['name'] ?? 'Profile boost' }} · {{ ucfirst($boost['state'] ?? 'available') }}</p>
                        @empty<p>No boosts on your account yet.</p>@endforelse
                    </section>
                @endif
                @if(is_array($products) && $products)
                    <div class="plans-grid">
                        @foreach($products as $product)
                            <article class="plan-card"><div class="plan-heading"><h2>{{ $product['name'] ?? $product['label'] ?? 'Membership option' }}</h2><p>{{ isset($product['amount_minor']) ? '₹'.number_format($product['amount_minor'] / 100, 0) : ($product['price_rupees'] ?? $product['price'] ?? '') }}</p></div>
                                <dl class="plan-details">@foreach($product as $key => $value)@if(is_scalar($value) && !in_array($key, ['name','label','price','price_rupees','slug','product_slug'], true))<div><dt>{{ ucwords(str_replace('_', ' ', $key)) }}</dt><dd>{{ $value }}</dd></div>@endif @endforeach</dl>
                                @if(($product['amount_minor'] ?? 0) > 0 && !empty(data_get($apiData, 'orders.transfer_instructions')) && ($product['available'] ?? true))
                                    <form class="plan-action form-stack" method="post" action="{{ route('web.action', ['action' => 'offline-order']) }}">@csrf
                                        <input type="hidden" name="kind" value="{{ $page === 'billing' ? 'membership' : 'boost' }}">
                                        <input type="hidden" name="product" value="{{ $product['slug'] ?? $product['product_slug'] ?? '' }}">
                                        <label>Transaction reference <input name="reference" minlength="6" maxlength="80" required></label>
                                        <button class="button" type="submit">Submit payment for review</button>
                                    </form>
                                @elseif(($product['amount_minor'] ?? 0) > 0 && ($product['available'] ?? true))
                                    <p class="plan-action">Payment instructions are not configured. <a href="/support">Contact support</a>.</p>
                                @else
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
                    <section class="billing-section"><h2>Recent orders</h2>
                        @forelse(data_get($apiData, 'orders.orders', []) as $order)<article class="dashboard-panel"><p>{{ ucfirst($order['kind'] ?? 'Order') }} · {{ ucfirst($order['status'] ?? 'pending') }}</p><p>{{ $order['product_name'] ?? $order['product_slug'] ?? '' }}</p></article>@empty<p>No orders yet.</p>@endforelse
                    </section>
                @endif
            @elseif($page === 'support')
                <section class="form-card"><h2>Contact member support</h2><form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'ticket']) }}">@csrf
                    <label>Topic <select name="topic" required><option value="general">General</option><option value="account">Account</option><option value="billing">Billing</option><option value="safety">Safety</option></select></label>
                    <label>Subject <input name="subject" maxlength="100" required></label><label>Details <textarea name="body" maxlength="3000" rows="5" required></textarea></label><button class="button" type="submit">Send support request</button>
                </form></section>
                @foreach($records['tickets'] ?? [] as $ticket)<article class="dashboard-panel"><h2>{{ $ticket['subject'] ?? 'Support request' }}</h2><p>{{ ucfirst($ticket['status'] ?? 'open') }}</p></article>@endforeach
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
