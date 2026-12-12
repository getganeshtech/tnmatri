@extends('web.layout')

@section('title', 'Profile preview | Tamizhan Matrimony')

@section('content')
    <section class="shell prose-page public-profile">
        <article class="public-profile-card">
            <div class="public-profile-portrait">
                @if(!empty($details['photo']))
                    <img src="{{ route('public.photo', ['photo' => $details['photo']]) }}" alt="Profile photo">
                @else
                    <span aria-hidden="true">{{ mb_substr($details['name'] ?: 'Profile', 0, 1) }}</span>
                @endif
            </div>
            <div class="public-profile-body">
                <header>
                    <p class="eyebrow">Profile preview</p>
                    <h1 translate="no">{{ $details['name'] ?: 'Profile' }}</h1>
                    <p class="public-profile-reference"><strong>Profile ID</strong> <span translate="no">{{ $details['profile_code'] }}</span></p>
                </header>
                <dl class="public-profile-details">
                    @foreach(['gender' => 'Gender', 'education' => 'Education details', 'occupation' => 'Job details', 'community' => 'Caste / community', 'star' => 'Star', 'rasi' => 'Rasi', 'family' => 'Family background'] as $field => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ filled($details[$field] ?? null) ? $details[$field] : 'Not shared' }}</dd></div>
                    @endforeach
                </dl>
                <div class="actions"><a class="button" href="/login">Sign in to connect</a></div>
            </div>
        </article>
    </section>
@endsection
