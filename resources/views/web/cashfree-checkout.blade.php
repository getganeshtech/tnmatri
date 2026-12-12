@extends('web.layout')

@section('title', 'Cashfree checkout')

@section('content')
    <section class="shell prose-page">
        <h1>Cashfree checkout</h1>
        <p>Continue to Cashfree to review the amount and complete your payment.</p>
        <button id="cashfree-pay" class="button" type="button" disabled>Continue to Cashfree</button>
        <p id="cashfree-status" role="status">Loading checkout…</p>
        <noscript><p>Enable JavaScript to use Cashfree checkout.</p></noscript>
        <a href="/billing?cashfree_order={{ $checkout['id'] }}">Check payment status</a>
    </section>

    <script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
    <script>
        const payButton = document.getElementById('cashfree-pay');
        const checkoutStatus = document.getElementById('cashfree-status');
        if (typeof window.Cashfree !== 'function') {
            checkoutStatus.textContent = 'Checkout could not load. Refresh the page to try again.';
        } else {
            const cashfree = window.Cashfree({mode: {{ \Illuminate\Support\Js::from($checkout['mode']) }}});
            payButton.disabled = false;
            checkoutStatus.textContent = '';
            payButton.addEventListener('click', async () => {
                payButton.disabled = true;
                try {
                    const result = await cashfree.checkout({
                        paymentSessionId: {{ \Illuminate\Support\Js::from($checkout['payment_session_id']) }},
                        redirectTarget: '_self',
                    });
                    if (result?.error) {
                        throw new Error('Checkout failed');
                    }
                } catch {
                    checkoutStatus.textContent = 'Could not open checkout. Please try again.';
                    payButton.disabled = false;
                }
            });
        }
    </script>
@endsection
