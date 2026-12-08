<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Facades\DB;

class EventActivityChart extends OperationsChart
{
    protected const ROLES = ['brand_admin', 'support'];

    protected static ?int $sort = 22;

    protected ?string $heading = 'Event bookings';

    protected ?string $description = 'Enquiries received and bookings confirmed';

    protected function series(int $brand): array
    {
        return [
            ['Enquiries', DB::table('event_bookings')->where('brand_id', $brand), 'created_at', '#884669', false],
            ['Confirmations', DB::table('event_bookings')->where('brand_id', $brand), 'booked_at', '#bd8253', false],
        ];
    }
}
