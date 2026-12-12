<?php

namespace App\Filament\Resources\EventBookingResource\Pages;

use App\Filament\Resources\EventBookingResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use App\Modules\Events\EventBooking;

class ManageEventBookings extends ManageRecords
{
    protected static string $resource = EventBookingResource::class;

    public function getTabs(): array
    {
        $scope = EventBookingResource::getEloquentQuery();
        $counts = (clone $scope)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tabs = ['all' => Tab::make('All records')->badge($counts->sum())];
        foreach ([
            'enquiries' => ['Enquiries', EventBooking::ENQUIRY_STATUSES],
            'bookings' => ['Bookings', EventBooking::BOOKING_STATUSES],
            'cancelled' => ['Cancelled', ['cancelled']],
        ] as $key => [$label, $statuses]) {
            $tabs[$key] = Tab::make($label)->badge($counts->only($statuses)->sum())
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status', $statuses));
        }
        $quotes = fn ($query) => $query->where(fn ($query) => $query->where('quote_rupees', '>', 0)->orWhereHas('quotations'));
        $tabs['quotations'] = Tab::make('Quotations')->badge($quotes(clone $scope)->count())->modifyQueryUsing($quotes);

        return ['all' => $tabs['all'], 'enquiries' => $tabs['enquiries'], 'quotations' => $tabs['quotations'], 'bookings' => $tabs['bookings'], 'cancelled' => $tabs['cancelled']];
    }
}
