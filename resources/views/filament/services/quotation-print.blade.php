<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Event quotation {{ $booking->public_id }}</title>
<style>
    body { max-width: 48rem; margin: 2rem auto; padding: 0 1rem; font: 1rem/1.5 system-ui, sans-serif; color: #271d26; }
    header { border-bottom: 3px solid #68223f; padding-bottom: 1rem; }
    h1 { margin: .25rem 0; } h2 { font-size: 1.15rem; } p { margin: .4rem 0; }
    .total { padding: 1rem; background: #f8ecf1; font-size: 1.2rem; }
    .notes { white-space: pre-wrap; overflow-wrap: anywhere; }
    @media print { button { display: none; } body { margin: 0; } }
</style>
<header><strong>{{ $brand->name }}</strong><h1>Event quotation</h1><p>Reference {{ $booking->public_id }}</p></header>
<main>
    <h2>Prepared for {{ $booking->contact_name }}</h2>
    <p>{{ \App\Modules\Events\EventBooking::KINDS[$booking->kind] }} · {{ $booking->city }}</p>
    <p>Event date {{ $booking->event_date?->format('d M Y') ?? 'To be agreed' }}</p>
    <h2>Requested services</h2>
    <ul>
        @foreach($booking->services ?? [] as $service)
            @if(isset(\App\Modules\Events\EventBooking::SERVICES[$service]))<li>{{ \App\Modules\Events\EventBooking::SERVICES[$service] }}</li>@endif
        @endforeach
    </ul>
    @if(filled($booking->quote_notes))<h2>Scope and terms</h2><p class="notes">{{ $booking->quote_notes }}</p>@endif
    <p class="total"><strong>Quoted amount ₹{{ number_format($booking->quote_rupees) }}</strong></p>
    <button type="button" onclick="window.print()">Print or save as PDF</button>
</main>
</html>
