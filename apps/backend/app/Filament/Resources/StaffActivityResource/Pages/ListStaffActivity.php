<?php

namespace App\Filament\Resources\StaffActivityResource\Pages;

use App\Filament\Resources\StaffActivityResource;
use Filament\Resources\Pages\ListRecords;

class ListStaffActivity extends ListRecords
{
    protected static string $resource = StaffActivityResource::class;

    protected static ?string $title = 'Staff activity';
}
