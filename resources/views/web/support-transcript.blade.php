<div data-support-transcript="{{ $ticket['public_id'] }}"
    data-revision="{{ $ticket['updated_at'] ?? '' }}:{{ $ticket['status'] }}:{{ count($ticket['messages'] ?? []) }}"
    data-closed="{{ $ticket['status'] === 'closed' ? 'true' : 'false' }}">
    <header class="support-thread-heading">
        <h3 translate="no">{{ $ticket['subject'] }}</h3>
        <p><span translate="no">{{ $ticket['public_id'] }}</span>
            <span class="support-thread-status" data-status="{{ $ticket['status'] }}">{{ \App\Modules\Support\Ticket::STATUSES[$ticket['status']] ?? $ticket['status'] }}</span></p>
    </header>
    <ol class="support-chat-messages" role="log" aria-live="polite">
        <li class="support-chat-mine"><strong>You</strong><p translate="no">{{ $ticket['body'] }}</p></li>
        @forelse($ticket['messages'] ?? [] as $message)
            <li @class(['support-chat-mine' => $message['sender'] !== 'support'])>
                <strong>{{ $message['sender'] === 'support' ? 'Support' : 'You' }}</strong>
                <p translate="no">{{ $message['body'] }}</p>
            </li>
        @empty
            @if(filled($ticket['reply'] ?? null))
                <li><strong>Support</strong><p translate="no">{{ $ticket['reply'] }}</p></li>
            @endif
        @endforelse
    </ol>
</div>
