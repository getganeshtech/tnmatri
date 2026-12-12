@extends('web.layout')

@section('title', 'Sign out')

@section('content')
    <section class="shell form-page">
        <form class="form-card form-stack" method="post" action="{{ route('web.action', ['action' => 'logout']) }}">
            @csrf
            <h1>Sign out</h1>
            <p>Your previous page expired. Confirm to sign out.</p>
            <button class="button" type="submit">Sign out</button>
            <a href="/dashboard">Back to dashboard</a>
        </form>
    </section>
@endsection
