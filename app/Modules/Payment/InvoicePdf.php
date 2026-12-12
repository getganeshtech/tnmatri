<?php

namespace App\Modules\Payment;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class InvoicePdf
{
    private string $stream = '';
    private const WINE = '0.48 0.035 0.13';
    private const GOLD = '0.87 0.56 0.08';
    private const PALE = '0.99 0.95 0.95';
    private const INK = '0.16 0.10 0.12';

    public function render(Invoice $invoice): string
    {
        $order = $invoice->order;
        $profile = $order->user?->profile;
        $payment = DB::table('payments')->where('order_id', $order->id)->first();
        $encryptedReference = $payment->transaction_number ?? $payment->reference ?? null;
        $reference = $encryptedReference ? Crypt::decryptString($encryptedReference) : 'Unavailable';
        $amount = $order->currency.' '.number_format($order->amount_minor / 100, 2);
        $mode = Orders::UPI_APPS[$payment->upi_app ?? ''] ?? ManualPaymentRequests::MODES[$payment->payment_mode ?? ''] ?? ucfirst($order->method);
        $date = $invoice->issued_at->copy()->timezone('Asia/Kolkata')->format('d M Y');
        $brand = $invoice->seller;
        if (str_contains(strtolower($brand), 'tamizhan')) {
            return (new TamizhanInvoiceLayout)->render($invoice, $payment, $mode, $reference);
        }
        $logoPath = resource_path('tamizhan-invoice-logo.jpg');
        $logo = str_contains(strtolower($brand), 'tamizhan') && is_file($logoPath) ? file_get_contents($logoPath) : null;
        $this->box(0, 0, 595, 842, '1 0.99 0.98');
        $this->box(0, 0, 595, 9, self::GOLD);
        if ($logo) {
            $this->stream .= "q 252 0 0 84 24 747 cm /Logo Do Q\n";
        } else {
            $this->text($brand, 32, 50, 27, self::WINE, 'F2');
        }
        $this->text('Matrimony services', 335, 51, 14, self::WINE, 'F2');
        $this->text(config('app.url'), 335, 72, 10);
        $this->box(0, 101, 595, 72, self::PALE);
        $this->box(0, 101, 320, 72, self::WINE);
        $this->box(0, 101, 320, 4, self::GOLD);
        $this->text('INVOICE', 32, 147, 31, '1 1 1', 'F2');
        $this->text('Invoice No: '.$invoice->number(), 335, 121, 10, self::WINE, 'F2');
        $this->text('Invoice Date: '.$date, 335, 139, 10);
        $this->text('Profile ID: '.($profile?->profile_code ?? 'Unavailable'), 335, 157, 10);
        $this->panel(25, 195, 260, 105, 'From');
        $this->panel(300, 195, 270, 105, 'To');
        $this->wrapped($brand, 38, 238, 12, 35, self::WINE, 'F2');
        $this->wrapped(config('app.url'), 38, 265, 10, 40);
        $this->wrapped($invoice->billing_name ?: ($profile?->display_name ?: $invoice->customer_email), 313, 238, 12, 34, self::WINE, 'F2');
        $this->wrapped($invoice->customer_email, 313, 275, 10, 42);
        $this->box(25, 320, 545, 120, self::PALE);
        $this->box(25, 320, 545, 28, self::WINE);
        foreach ([[35, 'Sl. No.'], [95, 'Particulars / Package name'], [355, 'Validity'], [470, 'Amount']] as [$x, $label]) {
            $this->text($label, $x, 339, 11, '1 1 1', 'F2');
        }
        foreach ([80, 340, 455] as $x) {
            $this->box($x, 348, .6, 92, self::GOLD);
        }
        $this->text('1', 45, 382, 12);
        $this->wrapped($order->product_name, 94, 371, 13, 31, self::WINE, 'F2');
        $this->text(ucfirst($order->kind), 94, 409, 10);
        $this->text($order->duration_hours ? ($order->duration_hours % 24 === 0 ? ($order->duration_hours / 24).' days' : $order->duration_hours.' hours') : '-', 355, 382, 11);
        $this->text($amount, 467, 382, 12, self::INK, 'F2');
        $this->panel(25, 464, 279, 132, 'Payment status');
        $this->box(207, 470, 85, 19, $invoice->voided_at ? self::WINE : '0.13 0.52 0.21');
        $this->text($invoice->voided_at ? 'VOID' : 'PAID', 231, 483, 11, '1 1 1', 'F2');
        $this->text('Payment mode: '.$mode, 37, 512, 10);
        $this->wrapped('Transaction: '.$reference, 37, 532, 10, 44);
        $this->text('Payment date: '.($payment->transaction_date ?? $order->paid_at?->copy()->timezone('Asia/Kolkata')->format('d M Y H:i') ?? $date), 37, 574, 10);
        $this->box(319, 464, 251, 132, self::PALE);
        $this->text('Subtotal', 332, 487, 12);
        $this->text($amount, 470, 487, 12, self::INK, 'F2');
        $this->text('Tax and discount details', 332, 516, 10);
        $this->text('Unavailable', 479, 516, 10);
        $this->box(319, 559, 251, 37, self::WINE);
        $this->text('Total paid', 332, 582, 14, '1 1 1', 'F2');
        $this->text($amount, 462, 582, 14, '1 1 1', 'F2');
        $this->panel(25, 616, 260, 91, 'Payment information');
        $this->wrapped('Request ID: '.$order->requestNumber(), 38, 659, 10, 40);
        $this->text('Payment recorded by '.$brand, 38, 682, 10);
        $this->panel(300, 616, 270, 91, 'Invoice information');
        $this->wrapped('Computer-generated invoice. Package benefits and validity follow the purchased plan. Contact support for assistance.', 313, 657, 10, 43);
        $this->text('Thank You!', 204, 761, 35, self::WINE, 'F3');
        $this->text('for choosing '.$brand, 173, 786, 14, self::INK, 'F3');
        $this->box(0, 813, 595, 29, self::WINE);
        $this->box(0, 809, 595, 4, self::GOLD);

        return Invoice::pdfDocument($this->stream, $logo);
    }

    private function panel(float $x, float $y, float $w, float $h, string $label): void
    {
        $this->box($x, $y, $w, $h, self::PALE);
        $this->box($x, $y, $w, 27, self::WINE);
        $this->text($label, $x + 12, $y + 18, 13, '1 1 1', 'F2');
    }

    private function box(float $x, float $y, float $w, float $h, string $color): void
    {
        $bottom = 842 - $y - $h;
        $this->stream .= "$color rg $x $bottom $w $h re f\n";
    }

    private function text(string $text, float $x, float $y, int $size, string $color = self::INK, string $font = 'F1'): void
    {
        $text = strtr(preg_replace('/[^\x20-\x7E]/', '?', Str::ascii($text)), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $baseline = 842 - $y;
        $this->stream .= "$color rg BT /$font $size Tf $x $baseline Td ($text) Tj ET\n";
    }

    private function wrapped(string $text, float $x, float $y, int $size, int $width, string $color = self::INK, string $font = 'F1'): void
    {
        $lines = explode("\n", wordwrap(Str::ascii($text), $width, "\n", true));
        foreach (array_slice($lines, 0, 3) as $i => $line) {
            $this->text($line, $x, $y + $i * ($size + 3), $size, $color, $font);
        }
    }
}
