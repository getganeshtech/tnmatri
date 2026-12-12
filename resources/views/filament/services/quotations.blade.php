<div class="space-y-4">
    <p><strong>{{ $booking->public_id }}</strong> · {{ $booking->contact_name }}</p>
    @forelse($booking->quotations->reverse() as $quote)
        <div class="border-t pt-3">
            <strong>₹{{ number_format($quote->amount_rupees) }}</strong> · {{ $quote->created_at?->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}
            <p class="whitespace-pre-wrap">{{ $quote->notes }}</p>
        </div>
    @empty
        <div><strong>₹{{ number_format($booking->quote_rupees ?? 0) }}</strong><p class="whitespace-pre-wrap">{{ $booking->quote_notes }}</p></div>
    @endforelse
</div>
