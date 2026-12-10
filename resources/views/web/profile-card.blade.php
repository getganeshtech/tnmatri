@php
    $profileId = $candidate['id'] ?? $candidate['public_id'] ?? null;
    $profileName = $candidate['name'] ?? $candidate['display_name'] ?? 'Profile';
    $profileCode = $candidate['profile_code'] ?? null;
@endphp
<article class="candidate">
    @if(!empty($candidate['photo']))
        <img class="candidate-photo" src="{{ $isMemberCard ? route('member.photo', ['photo' => $candidate['photo']]) : route('public.photo', ['photo' => $candidate['photo']]) }}" alt="Profile photo" loading="lazy">
    @else
        <div class="avatar" aria-hidden="true">{{ mb_substr($profileName, 0, 1) }}</div>
    @endif
    @if($profileCode)<p class="eyebrow">{{ $profileCode }}</p>@endif
    <h2>
        @if($isMemberCard && $profileId)
            <a href="{{ url('/profiles/'.$profileId) }}">{{ $profileName }}</a>
        @else
            {{ $profileName }}
        @endif
        @if(!empty($candidate['online']))<span class="presence-dot presence-dot-online" aria-label="Recently active"></span>@endif
    </h2>
    <p>
        @if(!empty($candidate['age'])){{ $candidate['age'] }} years · @endif
        {{ $candidate['city'] ?? 'Tamil Nadu' }}
    </p>
    @if(!empty($candidate['education']))<p>{{ $candidate['education'] }}</p>@endif
    @if(!empty($candidate['occupation']))<p>{{ $candidate['occupation'] }}</p>@endif
    @if($isMemberCard && $profileId)
        <div class="profile-actions">
            <a class="button button-outline button-small" href="{{ url('/profiles/'.$profileId) }}">View profile</a>
            <form method="post" action="{{ route('web.action', ['action' => 'interest']) }}">
                @csrf
                <input type="hidden" name="profile_id" value="{{ $profileId }}">
                <button class="button button-small" type="submit">Send interest</button>
            </form>
            <form method="post" action="{{ route('web.action', ['action' => 'shortlist-add']) }}">
                @csrf
                <input type="hidden" name="profile_id" value="{{ $profileId }}">
                <button class="button button-outline button-small" type="submit">Shortlist</button>
            </form>
        </div>
    @else
        <a class="text-link" href="/login">Sign in to connect</a>
    @endif
</article>
