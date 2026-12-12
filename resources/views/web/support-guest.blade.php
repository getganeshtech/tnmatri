@extends('web.layout')

@section('title', 'Guest support | Tamizhan Matrimony')

@section('content')
    <section class="shell discover">
        <h1>Guest support</h1>
        @include('web.support-chat', ['guest' => true])
    </section>
@endsection
