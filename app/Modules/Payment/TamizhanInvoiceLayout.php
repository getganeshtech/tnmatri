<?php

namespace App\Modules\Payment;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TamizhanInvoiceLayout
{
    private const WINE = '0.43 0.02 0.10';
    private const INK = '0.08 0.05 0.06';
    private array $widths;
    private string $stream = "q 595 0 0 842 0 0 cm /Logo Do Q\nq 0.563981 0 0 0.564722 0 0 cm\n";

    public function render(Invoice $invoice, ?object $payment, string $mode, string $reference): string
    {
        $this->widths = json_decode(file_get_contents(resource_path('fonts/poppins-invoice-widths.json')), true, flags: JSON_THROW_ON_ERROR);
        $order = $invoice->order;
        $profile = $order->user?->profile;
        $email = $invoice->customer_email;
        $name = $invoice->billing_name ?: $profile?->display_name;
        $website = config('matrimony.invoice.website');
        $support = config('matrimony.invoice.support_email');
        $address = config('matrimony.invoice.seller_address');
        $phone = config('matrimony.invoice.seller_phone');
        $date = $invoice->issued_at->copy()->timezone('Asia/Kolkata')->format('d M Y');

        $this->labels();
        $this->text('Trusted Tamil Matrimony Platform', 184, 193, 15, 265, color: self::WINE);
        $this->text($website, 751, 105, 21, 258, color: self::WINE);
        $this->text($support, 751, 142, 21, 258, color: self::WINE);
        $this->text($phone ?: 'Contact via email', 751, 179, 21, 258, bold: true, color: self::WINE);
        $this->text($invoice->number(), 812, 270, 21, 208, bold: true);
        $this->text($date, 812, 300, 21, 208);
        $this->text($profile?->profile_code ?: 'Unavailable', 812, 329, 21, 208);

        $this->text($invoice->seller, 69, 448, 24, 370, bold: true, color: self::WINE);
        $this->lines($address ?: $website."\n".$support, 69, 480, 20, 370, 3);
        $this->text($name ?: 'Customer', 510, 448, 24, 500, bold: true, color: self::WINE);
        $this->text($email, 510, 482, 20, 490);

        $this->text('1', 81, 717, 24, 35, bold: true);
        $this->text($order->product_name, 210, 665, 24, 392, bold: true, color: self::WINE);
        $details = [ucfirst($order->kind)];
        if ($order->contact_credits > 0) {
            $details[] = $order->contact_credits.' contact credits';
        }
        if ($order->boost_credits > 0) {
            $details[] = $order->boost_credits.' included boosts';
        }
        foreach ($details as $index => $detail) {
            $y = 693 + 25 * $index;
            $base = 1491 - $y;
            $this->stream .= "q 1 0 0 1 219 $base cm 0.21 0.74 0.27 rg 9 5 m 9 10 5 14 0 14 c -5 14 -9 10 -9 5 c -9 0 -5 -4 0 -4 c 5 -4 9 0 9 5 c f 1 1 1 RG 1.6 w -5 5 m -1 1 l 5 8 l S Q\n";
            $this->text($detail, 242, $y, 19, 355);
        }
        $this->validity($order);
        $this->money($order, 717, 25);
        $this->text('Order reference', 210, 835, 22, 390, bold: true, color: self::WINE);
        $this->text($order->requestNumber(), 211, 858, 18, 390);

        if ($invoice->voided_at) {
            $this->stream .= self::WINE." rg 320 539 150 35 re f\n";
        }
        $this->text($invoice->voided_at ? 'VOID' : 'PAID', 362, 944, 28, 100, bold: true, color: '1 1 1');
        $this->text($mode, 240, 988, 20, 273);
        $this->text($reference, 240, 1019, 20, 273);
        $paidDate = $payment->transaction_date ?? $order->paid_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A');
        $this->text($paidDate ?: 'Unavailable', 240, 1049, 20, 273);

        $this->money($order, 926, 22);
        $this->text('Not itemized', 868, 963, 18, 134, right: true);
        $this->text('Tax (GST)', 590, 999, 20, 207);
        $this->text('Not itemized', 868, 1000, 18, 134, right: true);
        $this->money($order, 1051, 26, '1 1 1');

        $this->text($mode, 203, 1200, 23, 357, bold: true, color: self::WINE);
        $this->text('Method recorded for this payment', 203, 1237, 17, 357);
        $this->lines("Computer-generated invoice. Valid without a physical signature.\nPackage benefits follow the selected package.\nFor assistance, contact our support team.", 630, 1170, 17, 380, 5);

        return Invoice::pdfDocument($this->stream."Q\n", file_get_contents(resource_path('tamizhan-invoice-poppins.jpg')), $this->widths);
    }

    private function labels(): void
    {
        $white = '1 1 1';
        foreach ([
            ['INVOICE', 137, 321, 56, 291, $white],
            ['Invoice No', 647, 270, 19, 144, self::WINE],
            ['Invoice Date', 647, 300, 19, 144, self::WINE],
            ['Profile ID', 647, 329, 19, 144, self::WINE],
            [':', 796, 270, 19, 10, self::WINE],
            [':', 796, 300, 19, 10, self::WINE],
            [':', 796, 329, 19, 10, self::WINE],
            ['From', 110, 404, 22, 73, $white],
            ['To', 560, 404, 22, 64, $white],
            ['Sl. No.', 52, 618, 20, 77, $white],
            ['Particulars / Package Name', 240, 618, 21, 328, $white],
            ['Validity', 678, 618, 21, 104, $white],
            ['Amount (₹)', 865, 618, 21, 131, $white],
            ['Payment Status', 98, 938, 21, 190, self::WINE],
            ['Payment Mode', 56, 988, 18, 150, self::INK],
            ['Transaction ID', 56, 1019, 18, 150, self::INK],
            ['Payment Date', 56, 1049, 18, 150, self::INK],
            ['Subtotal', 590, 926, 20, 190, self::INK],
            ['Discount', 590, 963, 20, 190, self::INK],
            ['Total Amount (₹)', 585, 1050, 22, 220, $white],
            ['Payment Methods', 258, 1136, 19, 235, self::WINE],
            ['Terms & Conditions', 657, 1136, 19, 310, self::WINE],
            ['Scan & Visit', 53, 1253, 15, 106, $white],
            ['Our Website', 53, 1274, 15, 106, $white],
        ] as [$label, $x, $y, $size, $width, $color]) {
            if (str_contains($label, '₹')) {
                $prefix = strstr($label, '₹', true);
                $this->text($prefix, $x, $y, $size, $width, bold: true, color: $color);
                $symbolX = (int) round($x + $this->width($prefix, $size, true));
                $this->rupee($symbolX, $y, $size, $color);
                $this->text(')', $symbolX + (int) round($size * .65), $y, $size, 20, bold: true, color: $color);
                continue;
            }
            $this->text($label, $x, $y, $size, $width, bold: true, color: $color);
        }
    }

    private function validity(Order $order): void
    {
        $hours = $order->duration_hours;
        $duration = $hours ? ($hours % 24 === 0 ? ($hours / 24).' days' : $hours.' hours') : 'Not applicable';
        $this->text($duration, 661, 697, 21, 142, bold: true);
        $table = match ($order->kind) {
            'membership' => 'subscriptions',
            'boost' => 'boost_orders',
            default => null,
        };
        $period = $table ? DB::table($table)->where('order_id', $order->id)->first(['starts_at', 'ends_at']) : null;
        if ($period?->starts_at && $period->ends_at) {
            $start = CarbonImmutable::parse($period->starts_at, 'UTC')->timezone('Asia/Kolkata')->format('d M Y');
            $end = CarbonImmutable::parse($period->ends_at, 'UTC')->timezone('Asia/Kolkata')->format('d M Y');
            $this->text($start.' to', 660, 724, 17, 148);
            $this->text($end, 661, 748, 17, 148);
        }
    }

    private function money(Order $order, int $y, int $size, string $color = self::INK): void
    {
        $amount = number_format($order->amount_minor / 100, 2);
        if ($order->currency !== 'INR') {
            $this->text($order->currency.' '.$amount, 827, $y, $size, 177, bold: true, color: $color, right: true);
            return;
        }
        $this->text($amount, 849, $y, $size, 155, bold: true, color: $color, right: true);
        $x = 1004 - $this->width($amount, $size, true) - $size * .72;
        $this->rupee($x, $y, $size, $color);
    }

    private function rupee(float $x, int $y, int $size, string $color): void
    {
        $base = 1491 - $y;
        $scale = $size / 24;
        $this->stream .= "q $scale 0 0 $scale $x $base cm $color RG 2.2 w 1 17 m 13 17 l 1 12 m 13 12 l 5 17 m 13 12 9 8 2 8 c 11 0 l S Q\n";
    }

    private function lines(string $value, int $x, int $y, int $size, int $maxWidth, int $maxLines): void
    {
        $wrapped = implode("\n", array_map(
            fn (string $line) => wordwrap(Str::ascii($line), (int) ($maxWidth / ($size * .52)), "\n", true),
            preg_split('/\R/', $value),
        ));
        foreach (array_slice(explode("\n", $wrapped), 0, $maxLines) as $i => $line) {
            $this->text($line, $x, $y + ($size + 4) * $i, $size, $maxWidth);
        }
    }

    private function text(string $value, int $x, int $y, int $size, int $maxWidth, bool $bold = false, string $color = self::INK, bool $right = false): void
    {
        $plain = trim(preg_replace('/[^\x20-\x7E]/', ' ', Str::ascii($value)));
        $width = max(1, $this->width($plain, $size, $bold));
        $scale = min(100, 100 * $maxWidth / $width);
        $offset = $right ? $x + $maxWidth - $width * $scale / 100 : $x;
        $font = $bold ? 'F2' : 'F1';
        $baseline = 1491 - $y;
        $safe = strtr($plain, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $this->stream .= "$color rg BT /$font $size Tf $scale Tz 1 0 0 1 $offset $baseline Tm ($safe) Tj ET\n";
    }

    private function width(string $value, int $size, bool $bold): float
    {
        $widths = $this->widths[$bold ? 'SemiBold' : 'Regular'];
        return array_sum(array_map(fn (string $char) => $widths[ord($char) - 32], str_split($value))) * $size / 1000;
    }
}
