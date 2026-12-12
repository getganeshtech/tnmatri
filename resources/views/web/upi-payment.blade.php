@extends('web.layout')

@section('title', 'Pay by UPI')

@section('content')
    @php
        $back = match ($package['kind'] ?? 'astrology') { 'boost' => '/my-boosts', 'astrology' => '/profile', default => '/billing' };
    @endphp
    <section class="shell prose-page">
        <a href="{{ $back }}">Back</a>
        @if($package)
        <h1>{{ $package['product_name'] }} · ₹{{ number_format($package['amount_minor'] / 100, 2) }}</h1>
        <div class="upi-payment-layout">
            <div class="upi-payment-card">
                <img src="{{ asset('payments/tamizhan-upi.png') }}?v=2" width="272" height="272" alt="Merchant UPI payment QR code">
                <div>
                    <h2>Scan and pay</h2>
                    <p>Confirm the payee is <strong>SONAA DIGITAL PRINTSV VIJAYA SAMUNDI</strong> and pay the exact amount above.</p>
                    <p>Submit the payment details below. The package activates after staff verify your payment.</p>
                </div>
            </div>
            <form class="form-stack form-card" data-receipt-upload method="post" enctype="multipart/form-data" action="{{ route('web.action', ['action' => 'upi-receipt']) }}">
                @csrf
                <input type="hidden" name="kind" value="{{ $package['kind'] }}">
                <input type="hidden" name="product" value="{{ $package['product_slug'] }}">
                <input type="hidden" name="client_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                @if($package['kind'] === 'astrology')
                    <label>Date of birth <input name="birth_date" type="date" required></label>
                    <label>Time of birth (local time) <input name="birth_time" type="time" required></label>
                    <label>Birth city and country <input name="birth_place" maxlength="120" required></label>
                @endif
                <label>Payment mode <select name="upi_app" required><option value="">Select your UPI app</option>@foreach($modes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label>UPI transaction reference number <input name="reference" minlength="6" maxlength="80" required></label>
                <label>Payment date <input type="date" name="transaction_date" max="{{ now('Asia/Kolkata')->toDateString() }}" required></label>
                <label>Payment screenshot (up to 4 MB) <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required></label>
                <button class="button" type="submit">Submit payment for review</button>
                <p data-upload-status role="status"></p>
                <div data-upload-results></div>
                <dialog class="payment-result" data-payment-result aria-labelledby="payment-result-title">
                    <div class="payment-result-icon" aria-hidden="true">✓</div>
                    <h2 id="payment-result-title">Payment details submitted</h2>
                    <progress value="100" max="100" aria-label="Upload 100% complete"></progress>
                    <p>100% complete</p>
                    <p>We’ll notify you after finance reviews your payment.</p>
                    <a class="button" href="{{ $back }}">Return to packages</a>
                </dialog>
            </form>
        </div>
        @else
            <h1>Astrology report</h1><p>New requests require an approved profile and an enabled payment option.</p>
        @endif
        @foreach($astrologyHistory ?? [] as $item)
            <article class="dashboard-panel">
                <h2>{{ $item['reference'] }} · {{ $item['report'] ? 'Report ready' : match ($item['status']) { 'paid' => 'Awaiting preparation', 'pending' => 'Awaiting payment review', default => ucfirst($item['status']) } }}</h2>
                @if($item['report'])<p style="white-space: pre-wrap">{{ $item['report'] }}</p>@endif
            </article>
        @endforeach
    </section>
    <script src="{{ asset('js/member-upload.js') }}?v=payment-result-1" defer></script>
@endsection
