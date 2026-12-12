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
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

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
        return $table->heading('Open Reports')
            ->searchPlaceholder('Search report or profile ID')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('serial')->label('Sl. No.')->rowIndex(),
                TextColumn::make('public_id')->label('Report ID')->searchable()->wrap(),
                TextColumn::make('subject.profile_code')->label('Reported Profile')
                    ->default(fn (Report $record) => $record->subject?->public_id)
                    ->searchable(['profile_code', 'public_id'])->wrap(),
                TextColumn::make('reason')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => Str::headline($state)),
                TextColumn::make('created_at')->label('Submitted (IST)')->dateTime('j M Y, g:i A', 'Asia/Kolkata')->sortable()->wrap(),
            ])
            ->defaultSort('created_at')
            ->recordActions([
                Action::make('resolve')->label('Read and Resolve')->button()->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->modalDescription(fn (Report $record) => $record->details ?: 'No additional details were submitted.')
                    ->schema([
                        Textarea::make('outcome')->label('Internal decision')->required()->maxLength(3000),
                        Toggle::make('suspend')->label('Suspend this profile')->default(false),
                    ])
                    ->action(function (Report $record, array $data): void {
                        app(CaseReview::class)->resolveReport(Filament::auth()->user(), $record->id, $data['outcome'], (bool) $data['suspend']);
                        Notification::make()->title('Report resolved')->success()->send();
                    }),
            ], position: RecordActionsPosition::AfterCells)
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading(fn (ReviewReports $livewire): string => filled($livewire->getTableSearch()) ? 'No matching reports' : 'No open reports')
            ->emptyStateDescription(fn (ReviewReports $livewire): string => filled($livewire->getTableSearch())
                ? 'Try a different report or profile ID.'
                : 'Reports submitted by members will appear here for staff review.');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewReports::route('/')];
    }
}
