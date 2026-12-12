@php
    $name = filled($profile['name'] ?? null) ? $profile['name'] : 'Member';
    $profileRef = $profile['id'] ?? $itemId;
    $shareUrl = ! empty($profile['profile_code']) ? route('public.profile', ['item' => $profile['profile_code']]) : null;
    $portrait = $profile['photo'] ?? null;
    $gallery = array_diff($profile['gallery'] ?? [], [$portrait]);
    $location = implode(' · ', array_filter([
        isset($profile['age']) ? $profile['age'].' years' : null,
        $profile['city'] ?? null,
    ]));
    $career = implode(' · ', array_filter([$profile['education'] ?? null, $profile['occupation'] ?? null]));
    $formatValue = fn (string $value) => preg_replace_callback(
        '/(?<![\p{L}\p{N}])\p{Ll}/u',
        fn ($match) => mb_strtoupper($match[0]),
        str_replace('_', ' ', $value),
    );
    $choiceFields = ['gender', 'marriage_status', 'mother_tongue', 'religion', 'community', 'diet', 'father_name', 'mother_name', 'brothers', 'sisters', 'padham'];
    $listFields = ['background', 'lifestyle', 'interests'];
@endphp

<section class="member-profile-header profile-header-card" aria-labelledby="member-profile-name">
    <div class="member-profile-portrait">
        @if($portrait)
            <a href="{{ route('member.photo', ['photo' => $portrait]) }}" aria-label="Open profile photo" data-photo-viewer-link>
                <img src="{{ route('member.photo', ['photo' => $portrait]) }}" alt="Profile photo">
            </a>
        @else
            <span aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
        @endif
    </div>
    <div class="member-profile-summary">
        @if(!empty($profile['profile_code']))<p class="member-profile-code" translate="no">{{ $profile['profile_code'] }}</p>@endif
        <h1 id="member-profile-name" translate="no">{{ $name }}</h1>
        @if($location !== '')<p>{{ $location }}</p>@endif
        @if($career !== '')<p>{{ $career }}</p>@endif
    </div>
    <div class="profile-actions member-profile-actions">
        <form method="post" action="{{ route('web.action', ['action' => 'interest']) }}">
            @csrf
            <input type="hidden" name="profile_id" value="{{ $profileRef }}">
            <button class="button button-small" type="submit">Send interest</button>
        </form>
        <form method="post" action="{{ route('web.action', ['action' => 'shortlist-add']) }}">
            @csrf
            <input type="hidden" name="profile_id" value="{{ $profileRef }}">
            <button class="button button-outline button-small" type="submit">Add to shortlist</button>
        </form>
        <a class="text-link" href="{{ url('/report/'.$profileRef) }}">Report profile</a>
    </div>
    <div class="member-profile-tools">
        @if($shareUrl)
            <details class="member-profile-share" data-profile-share>
                <summary class="button button-outline button-small"><x-heroicon-o-share aria-hidden="true" /> Share profile</summary>
                <div class="member-share-options">
                    <a href="https://wa.me/?text={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                    <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer">Facebook</a>
                    <a href="mailto:?subject={{ rawurlencode('Matrimony profile '.$profile['profile_code']) }}&amp;body={{ rawurlencode($shareUrl) }}">Email</a>
                    <button type="button" data-profile-copy hidden>Copy for Instagram</button>
                    <button type="button" data-profile-native-share hidden>More apps</button>
                </div>
                <label class="member-share-link">Public profile link
                    <input type="url" value="{{ $shareUrl }}" readonly>
                </label>
                <p role="status" class="member-share-status"></p>
            </details>
            <script src="{{ asset('js/member-profile-share.js') }}?v=1" defer></script>
        @endif
        <a class="button button-outline button-small member-profile-print" href="{{ route('member.profile.print', ['item' => $profileRef]) }}"><x-heroicon-o-printer aria-hidden="true" /> Print / PDF</a>
    </div>
</section>

<section class="profile-detail-section member-profile-gallery" aria-labelledby="member-gallery-title">
    <h2 id="member-gallery-title">Photo gallery</h2>
    @if($gallery)
        <ul>
            @foreach($gallery as $photo)
                <li>
                    <a href="{{ route('member.photo', ['photo' => $photo]) }}" aria-label="Open gallery photo {{ $loop->iteration }}" data-photo-viewer-link>
                        <img src="{{ route('member.photo', ['photo' => $photo]) }}" alt="Gallery photo {{ $loop->iteration }}" loading="lazy">
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <p>{{ $portrait ? 'No additional photos shared.' : 'No photos shared.' }}</p>
    @endif
</section>

@if($portrait || $gallery)
    <dialog class="member-photo-viewer" aria-labelledby="member-photo-title" data-photo-viewer>
        <header class="member-photo-toolbar">
            <h2 id="member-photo-title">Profile photo</h2>
            <form method="dialog">
                <button class="member-photo-control" type="submit" autofocus>Close</button>
            </form>
        </header>
        <div class="member-photo-stage" data-photo-stage>
            <p role="status" data-photo-status></p>
            <img alt="" hidden>
        </div>
        <div class="member-photo-footer">
            <button class="member-photo-control" type="button" data-photo-zoom aria-pressed="false" disabled>Zoom in</button>
        </div>
    </dialog>
    <script src="{{ asset('js/member-photo-viewer.js') }}?v=1" defer></script>
@endif

<div class="profile-detail-grid member-profile-details">
    @foreach($profile['detail'] ?? [] as $section => $fields)
        @php
            $visibleFields = array_filter($fields, fn ($value) => is_scalar($value) && filled($value));
            if ($section === 'birth') {
                $visibleFields += array_fill_keys(['rasi', 'nakshatra', 'padham'], 'Not provided');
            }
        @endphp
        @if($visibleFields)
            <section class="profile-detail-section">
                <h2>{{ ucfirst($section) }}</h2>
                <dl>
                    @foreach($visibleFields as $label => $value)
                        <dt>{{ $formatValue($label) }}</dt>
                        <dd>
                            @if(in_array($label, $listFields, true))
                                <ul class="member-profile-tags">
                                    @foreach(array_filter(array_map('trim', explode(',', $value))) as $choice)
                                        <li>{{ $formatValue($choice) }}</li>
                                    @endforeach
                                </ul>
                            @elseif($label === 'diet' && $value === 'nonvegetarian')
                                Non-Vegetarian
                            @else
                                {{ in_array($label, $choiceFields, true) ? $formatValue($value) : $value }}
                            @endif
                        </dd>
                    @endforeach
                </dl>
            </section>
        @endif
    @endforeach
</div>
