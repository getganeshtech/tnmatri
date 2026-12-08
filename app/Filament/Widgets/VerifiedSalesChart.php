<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Facades\DB;

class VerifiedSalesChart extends OperationsChart
{
    protected const ROLES = ['brand_admin', 'finance'];

    protected static ?int $sort = 21;

    protected ?string $heading = 'Verified sales';

    protected ?string $description = 'Gross amount by payment date in INR';

    protected function series(int $brand): array
    {
        return [
            ['Memberships (₹)', DB::table('orders')->where('brand_id', $brand)->where('status', 'paid')->where('kind', 'membership'), 'paid_at', '#884669', true],
            ['Boosts (₹)', DB::table('orders')->where('brand_id', $brand)->where('status', 'paid')->where('kind', 'boost'), 'paid_at', '#bd8253', true],
        ];
    }
}
