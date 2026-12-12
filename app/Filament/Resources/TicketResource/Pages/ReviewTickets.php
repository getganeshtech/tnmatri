<?php

namespace App\Filament\Resources\TicketResource\Pages;

use App\Filament\Resources\TicketResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use App\Modules\Support\Ticket;

class ReviewTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;

    public function getTabs(): array
    {
        $counts = TicketResource::getEloquentQuery()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tabs = ['all' => Tab::make('All tickets')->badge($counts->sum())];
        foreach (Ticket::STATUSES as $status => $label) {
            $tabs[$status] = Tab::make($label)->badge($counts->get($status, 0))->modifyQueryUsing(fn ($query) => $query->where('status', $status));
        }

        return $tabs;
    }
}
