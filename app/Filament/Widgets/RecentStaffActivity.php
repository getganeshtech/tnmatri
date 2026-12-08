<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\StaffActivityResource;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentStaffActivity extends TableWidget
{
    protected static ?int $sort = 30;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return StaffActivityResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return StaffActivityResource::table($table)->query(StaffActivityResource::getEloquentQuery())
            ->heading('Recent staff activity')->paginated([5, 10])->defaultPaginationPageOption(5)
            ->headerActions([Action::make('viewHistory')->label('Full activity log')->url(StaffActivityResource::getUrl())]);
    }
}
