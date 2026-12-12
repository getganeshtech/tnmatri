<?php

namespace App\Filament\Resources\MailChannelResource\Pages;

use App\Filament\Resources\MailChannelResource;
use Filament\Resources\Pages\ListRecords;

class ListMailChannels extends ListRecords
{
    protected static string $resource = MailChannelResource::class;
    protected static ?string $title = 'Email delivery settings';
}
