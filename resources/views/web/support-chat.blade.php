@php
    $callback = request()->query('channel') === 'phone';
@endphp
<div class="support-chat" data-support-chat="{{ route($guest ? 'support.guest.transcripts' : 'support.member.transcripts') }}">
    <section id="support-ticket" class="support-chat-compose">
        <div class="support-chat-heading">
            <x-heroicon-o-chat-bubble-left-right aria-hidden="true" />
            <div>
                <h2>{{ $callback ? 'Request a callback' : 'Message the support team' }}</h2>
                @if($callback)
                    <p>Include your phone number and a convenient time for us to call.</p>
                @elseif($guest)
                    <p>Use this same browser to return and see staff replies.</p>
                @endif
            </div>
        </div>
        @if($errors->any())<p class="notice" role="alert">{{ $errors->first() }}</p>@endif
        <form class="form-stack" method="post" action="{{ $guest ? route('support.guest.start') : route('web.action', ['action' => 'ticket']) }}">
            @csrf
            <label>Topic
                <select name="topic" required>
                    @foreach(['general' => 'General', 'account' => 'Account', 'billing' => 'Billing', 'safety' => 'Safety'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('topic') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Subject <input name="subject" maxlength="100" value="{{ old('subject', $callback ? 'Phone support request' : '') }}" required></label>
            <label>Message <textarea name="body" maxlength="3000" rows="4" required>{{ old('subject') ? old('body') : '' }}</textarea></label>
            <button class="button" type="submit">Send message</button>
        </form>
    </section>
    <section id="support-conversations" class="support-chat-conversations">
        <h2>Support conversations</h2>
        @forelse($tickets as $ticket)
            <article class="support-chat-thread" id="thread-{{ $ticket['public_id'] }}" data-support-thread="{{ $ticket['public_id'] }}">
                @include('web.support-transcript')
                <form class="support-chat-reply" data-support-reply method="post"
                    action="{{ $guest ? route('support.guest.reply', ['ticket' => $ticket['public_id']]) : route('web.action', ['action' => 'ticket-reply']) }}"
                    @if($ticket['status'] === 'closed') hidden @endif>
                    @csrf
                    <input type="hidden" name="ticket" value="{{ $ticket['public_id'] }}">
                    <label>Reply <textarea name="body" maxlength="3000" rows="2" required>{{ old('ticket') === $ticket['public_id'] ? old('body') : '' }}</textarea></label>
                    <button class="button button-small" type="submit">Send reply</button>
                </form>
            </article>
        @empty
            <p class="support-chat-empty">No support conversations yet. <a href="#support-ticket">Send a message to get started.</a></p>
        @endforelse
    </section>
</div>
@if($tickets)
    <script src="{{ asset('js/support-chat.js') }}?v=1" defer></script>
@endif
