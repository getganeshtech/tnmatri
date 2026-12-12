<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileDirectoryResource;
use Filament\Resources\Pages\ListRecords;

class ListProfiles extends ListRecords
{
    protected static string $resource = ProfileDirectoryResource::class;

    protected static ?string $title = 'Profile directory';

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()->label('New Profile'), \Filament\Actions\Action::make('members')->label('All members')
            ->url(\App\Filament\Resources\MemberDirectoryResource::getUrl('index'))];
    }
}
