<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReportResource\Pages\ReviewReports;
use App\Filament\StaffUser;
use App\Modules\Support\CaseReview;
use App\Modules\Support\Report;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReportResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Members & safety';

    protected static ?string $model = Report::class;

    protected static ?string $navigationLabel = 'Safety reports';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('moderator', 'brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0)->where('status', 'open');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('public_id')->label('Report')->searchable(),
            TextColumn::make('subject.public_id')->label('Reported profile')->searchable(),
            TextColumn::make('reason'),
            TextColumn::make('created_at')->dateTime(),
        ])->defaultSort('created_at')->recordActions([
            Action::make('resolve')->label('Read and resolve')->modalDescription(fn (Report $record) => $record->details ?: 'No additional details were submitted.')
                ->schema([
                    Textarea::make('outcome')->label('Internal decision')->required()->maxLength(3000),
                    Toggle::make('suspend')->label('Suspend this profile')->default(false),
                ])
                ->action(function (Report $record, array $data): void {
                    app(CaseReview::class)->resolveReport(Filament::auth()->user(), $record->id, $data['outcome'], (bool) $data['suspend']);
                    Notification::make()->title('Report resolved')->success()->send();
                }),
        ])->emptyStateHeading('No open reports');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewReports::route('/')];
    }
}
