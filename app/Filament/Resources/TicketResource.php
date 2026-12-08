<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TicketResource\Pages\ReviewTickets;
use App\Filament\StaffUser;
use App\Modules\Support\CaseReview;
use App\Modules\Support\Ticket;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TicketResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Client services';

    protected static ?string $model = Ticket::class;

    protected static ?string $navigationLabel = 'Support tickets';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('support', 'brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0)->where('status', 'open');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('public_id')->label('Ticket')->searchable(),
            TextColumn::make('topic'),
            TextColumn::make('subject')->wrap(),
            TextColumn::make('created_at')->dateTime(),
        ])->defaultSort('created_at')->recordActions([
            Action::make('reply')->label('Read and reply')->modalDescription(fn (Ticket $record) => $record->body)
                ->schema([Textarea::make('reply')->required()->maxLength(3000)])
                ->action(function (Ticket $record, array $data): void {
                    app(CaseReview::class)->reply(Filament::auth()->user(), $record->id, $data['reply']);
                    Notification::make()->title('Reply saved')->success()->send();
                }),
        ])->emptyStateHeading('No open tickets');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewTickets::route('/')];
    }
}
