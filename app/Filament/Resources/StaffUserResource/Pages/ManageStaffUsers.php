<?php

namespace App\Filament\Resources\StaffUserResource\Pages;

use App\Filament\Resources\StaffUserResource;
use App\Filament\StaffUser;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;

class ManageStaffUsers extends ManageRecords
{
    protected static string $resource = StaffUserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add staff member')
                ->mutateDataUsing(function (array $data): array {
                    $staff = Filament::auth()->user();
                    abort_unless($staff instanceof StaffUser && $staff->allows('brand_admin'), 403);
                    $data['brand_id'] = $staff->brand_id;

                    return $data;
                }),
        ];
    }
}
