<?php

namespace App\Modules\Payment;

use App\Modules\Brand\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'brand_id', 'seller', 'customer_email', 'issued_at'];

    protected $casts = ['issued_at' => 'datetime', 'voided_at' => 'datetime'];

    public static function issue(Order $order): self
    {
        abort_unless($order->status === 'paid', 409, 'Payment verification is required before issuing an invoice.');

        return self::firstOrCreate(['order_id' => $order->id], [
            'brand_id' => $order->brand_id, 'seller' => Brand::findOrFail($order->brand_id)->name,
            'customer_email' => $order->user->email, 'issued_at' => $order->paid_at ?? now(),
        ]);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function number(): string
    {
        return sprintf('TN-INV-%08d', $this->order_id);
    }

    public function pdf(): string
    {
        return (new InvoicePdf)->render($this);
    }

    public static function pdfDocument(string $stream, ?string $logo = null, array $poppinsWidths = []): string
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 6 0 R /F3 7 0 R >>'.($logo ? ' /XObject << /Logo 8 0 R >>' : '').' >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Italic >>',
        ];
        if ($logo) {
            [$width, $height] = getimagesizefromstring($logo);
            $objects[] = "<< /Type /XObject /Subtype /Image /Width $width /Height $height /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($logo)." >>\nstream\n".$logo."\nendstream";
        }
        foreach ($poppinsWidths as $weight => $widths) {
            $name = 'Poppins-'.$weight;
            $font = file_get_contents(resource_path('fonts/'.$name.'.ttf'));
            $fontId = count($objects) + 1;
            $descriptorId = $fontId + 1;
            $fileId = $fontId + 2;
            $fontKey = $weight === 'Regular' ? '/F1' : '/F2';
            $originalId = $weight === 'Regular' ? 4 : 6;
            $objects[2] = str_replace("$fontKey $originalId 0 R", "$fontKey $fontId 0 R", $objects[2]);
            $objects[] = "<< /Type /Font /Subtype /TrueType /BaseFont /$name /FirstChar 32 /LastChar 126 /Widths [".implode(' ', $widths)."] /Encoding /WinAnsiEncoding /FontDescriptor $descriptorId 0 R >>";
            $objects[] = "<< /Type /FontDescriptor /FontName /$name /Flags 32 /FontBBox [-310 -450 1400 1100] /Ascent 1050 /Descent -350 /CapHeight 700 /ItalicAngle 0 /StemV 80 /FontFile2 $fileId 0 R >>";
            $length = strlen($font);
            $objects[] = "<< /Length $length /Length1 $length >>\nstream\n".$font."\nendstream";
        }
        $size = count($objects) + 1;
        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n$object\nendobj\n";
        }
        $offset = strlen($pdf);

        return $pdf."xref\n0 {$size}\n{$xref}trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$offset}\n%%EOF\n";
    }
}
