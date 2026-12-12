<?php

namespace App\Filament\Resources\MemberDirectoryResource\Pages;

use App\Filament\Resources\MemberDirectoryResource;
use App\Filament\Resources\ProfileDirectoryResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberDirectoryResource::class;

    protected static ?string $title = 'All members';

    protected function getHeaderActions(): array
    {
        return [Action::make('profiles')->label('Profile directory')->url(ProfileDirectoryResource::getUrl('index'))];
    }
}
