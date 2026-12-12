@use('App\Filament\ProfilePurchases')
@php($membershipStatus = ProfilePurchases::status($membership->membership_start, $membership->membership_expiry))
<div class="space-y-4">
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.75rem">
        @foreach([
            'Latest Membership' => $membership->membership_name ?? 'Free',
            'Paid Membership Status' => $membershipStatus,
            'Starts (IST)' => ProfilePurchases::date($membership->membership_start),
            'Expires (IST)' => ProfilePurchases::date($membership->membership_expiry),
            'Contact Credits Available' => $membershipStatus === 'Active' ? $membership->membership_contacts : 0,
            'Included Boosts Available' => $membershipStatus === 'Active' ? $membership->membership_boosts : 0,
        ] as $label => $value)
            <div><dt class="text-sm text-gray-500">{{ $label }}</dt><dd><strong>{{ $value }}</strong></dd></div>
        @endforeach
    </dl>
    <h3><strong>Purchase History</strong></h3>
    @if($orders->isEmpty())
        <p>No purchases on this page.</p>
    @else
        <div style="overflow-x:auto">
            <table class="fi-ta-table" style="width:100%; text-align:start">
                <thead><tr>
                    @foreach(['Request ID', 'Package', 'Type', 'Amount', 'Payment Method', 'Order Status', 'Ordered (IST)', 'Verified (IST)', 'Package Status', 'Starts (IST)', 'Expiry (IST)', 'Invoice'] as $label)
                        <th scope="col" style="padding:.5rem;text-align:start">{{ $label }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach($orders as $order)
                        @php($packageStatus = $order->status !== 'paid' || $order->kind === 'astrology' ? '—' : ($order->kind === 'boost' && ! $order->package_start ? 'Awaiting Schedule' : ProfilePurchases::status($order->package_start, $order->package_expiry)))
                        @php($invoiceLabel = $order->invoice_id ? (new \App\Modules\Payment\Invoice(['order_id' => $order->id]))->number() : '—')
                        <tr class="fi-ta-row">
                            @foreach([$order->requestNumber(), $order->product_name, ucfirst($order->kind), $order->currency.' '.number_format($order->amount_minor / 100, 2), ProfilePurchases::paymentMethod($order), ucfirst($order->status), ProfilePurchases::date($order->getRawOriginal('created_at')), ProfilePurchases::date($order->getRawOriginal('paid_at')), $packageStatus, ProfilePurchases::date($order->package_start), ProfilePurchases::date($order->package_expiry), $invoiceLabel.($order->invoice_voided_at ? ' (Voided)' : '')] as $value)
                                <td style="padding:.5rem">{{ $value }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if($orders->previousPageUrl() || $orders->nextPageUrl())
        <nav aria-label="Purchase History Pagination" class="flex gap-4">
            @if($orders->previousPageUrl())<a href="{{ $orders->previousPageUrl() }}">Previous Purchases</a>@endif
            @if($orders->nextPageUrl())<a href="{{ $orders->nextPageUrl() }}">Next Purchases</a>@endif
        </nav>
    @endif
</div>
