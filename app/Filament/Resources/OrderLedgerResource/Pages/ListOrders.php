<?php

namespace App\Filament\Resources\OrderLedgerResource\Pages;

use App\Filament\Resources\OrderLedgerResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderLedgerResource::class;

    protected static ?string $title = 'Order ledger';
}
