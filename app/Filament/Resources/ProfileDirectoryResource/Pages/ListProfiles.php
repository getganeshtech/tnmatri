<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileDirectoryResource;
use Filament\Resources\Pages\ListRecords;

class ListProfiles extends ListRecords
{
    protected static string $resource = ProfileDirectoryResource::class;

    protected static ?string $title = 'Profile directory';
}
