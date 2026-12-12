<div class="space-y-4">
    <div><strong>{{ $ticket->subject }}</strong><p>{{ $ticket->user_id === null ? 'Website guest' : 'Member account' }}</p><p class="whitespace-pre-wrap">{{ $ticket->body }}</p></div>
    @forelse($ticket->messages as $message)
        <div class="border-t pt-3"><strong>{{ $message->sender === 'support' ? 'Support' : ($ticket->user_id === null ? 'Guest' : 'Member') }}</strong>
            <small>{{ $message->created_at?->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}</small>
            <p class="whitespace-pre-wrap">{{ $message->body }}</p></div>
    @empty
        @if(filled($ticket->reply))<div><strong>Support</strong><p class="whitespace-pre-wrap">{{ $ticket->reply }}</p></div>@endif
    @endforelse
</div>
