@php
    $profileId = $candidate['id'] ?? $candidate['public_id'] ?? null;
    $profileName = $candidate['name'] ?? $candidate['display_name'] ?? 'Profile';
    $profileCode = $candidate['profile_code'] ?? null;
    $profileUrl = $isMemberCard
        ? ($profileId ? url('/profiles/'.$profileId) : null)
        : ($profileCode ? route('public.profile', ['item' => $profileCode]) : null);
    $isPreviewLayout = $isPreviewLayout ?? false;
@endphp
<article @class(['candidate', 'candidate-home' => $isPreviewLayout, 'candidate-suggested' => $isSuggestedMatch ?? false])>
    @if(!empty($candidate['photo']))
        <img class="candidate-photo" src="{{ $isMemberCard ? route('member.photo', ['photo' => $candidate['photo']]) : route('public.photo', ['photo' => $candidate['photo']]) }}" alt="Profile photo" loading="lazy">
    @else
        <div class="avatar" aria-hidden="true">{{ mb_substr($profileName, 0, 1) }}</div>
    @endif
    @if($isPreviewLayout)
        <div class="candidate-home-details">
            @if($profileCode)<p class="candidate-reference">{{ $profileCode }}</p>@endif
            <h3><span>Name:</span>
                @if($profileUrl)<a href="{{ $profileUrl }}" translate="no">{{ $profileName }}</a>
                @else <span translate="no">{{ $profileName }}</span>@endif
                @if($isMemberCard && !empty($candidate['online']))<span class="presence-dot presence-dot-online" aria-label="Recently active"></span>@endif
            </h3>
            <dl>
                <div class="candidate-home-location">
                    <div><dt>Age:</dt><dd>{{ isset($candidate['age']) ? $candidate['age'] : 'Not provided' }}@if(isset($candidate['age'])) <span>Years</span>@endif</dd></div>
                    <div><dt>City:</dt><dd>{{ $candidate['city'] ?? 'Tamil Nadu' }}</dd></div>
                </div>
                <div><dt>Education Qualification:</dt><dd>{{ ($candidate['education'] ?? null) ?: 'Not provided' }}</dd></div>
                <div><dt>Jobs:</dt><dd>{{ ($candidate['occupation'] ?? null) ?: 'Not provided' }}</dd></div>
            </dl>
        </div>
    @else
    <div class="candidate-details">
        @if($profileCode)<p class="eyebrow">{{ $profileCode }}</p>@endif
        <h2>
            @if($profileUrl)
                <a href="{{ $profileUrl }}">{{ $profileName }}</a>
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
    </div>
    @endif
    @if($isMemberCard && $profileId)
        <div @class(['profile-actions' => !$isPreviewLayout, 'candidate-home-actions candidate-home-member-actions' => $isPreviewLayout])>
            <a class="button button-outline button-small" href="{{ $profileUrl }}">View profile</a>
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
    @elseif($isPreviewLayout)
        <div class="candidate-home-actions">
            @if($profileUrl)<a class="button button-outline" href="{{ $profileUrl }}">View Profile</a>@endif
            <a class="button" href="/login">Sign in to Connect</a>
        </div>
    @else
        <a class="text-link" href="/login">Sign in to connect</a>
    @endif
</article>
