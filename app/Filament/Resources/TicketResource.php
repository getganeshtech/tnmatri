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

    protected static ?string $navigationLabel = 'Support conversations';
    protected static ?string $modelLabel = 'Support ticket';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('support', 'brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('public_id')->label('Ticket')->searchable(),
            TextColumn::make('topic')->formatStateUsing(fn (string $state) => ucfirst($state)),
            TextColumn::make('channel')->label('Channel')->badge()
                ->state(fn (Ticket $record) => $record->user_id === null ? 'Guest' : 'Member')
                ->color(fn (string $state) => $state === 'Guest' ? 'warning' : 'info'),
            TextColumn::make('subject')->wrap(),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => Ticket::STATUSES[$state] ?? ucfirst($state))
                ->color(fn (string $state) => match ($state) { 'open' => 'warning', 'answered' => 'info', default => 'gray' }),
            TextColumn::make('updated_at')->label('Last activity')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('updated_at', 'desc')->poll('15s')->filters([
            \Filament\Tables\Filters\SelectFilter::make('topic')->options(['account' => 'Account', 'billing' => 'Billing', 'safety' => 'Safety', 'general' => 'General']),
        ])->recordActions([
            Action::make('read')->label('View conversation')->modalContent(fn (Ticket $record) => view('filament.services.ticket-thread', ['ticket' => $record->load('messages')]))->modalSubmitAction(false),
            Action::make('reply')->label('Reply')->visible(fn (Ticket $record) => $record->status !== 'closed')
                ->modalContent(fn (Ticket $record) => view('filament.services.ticket-thread', ['ticket' => $record->load('messages')]))
                ->schema([Textarea::make('reply')->required()->maxLength(3000)])
                ->action(function (Ticket $record, array $data): void {
                    app(CaseReview::class)->reply(Filament::auth()->user(), $record->id, $data['reply']);
                    Notification::make()->title('Reply saved')->success()->send();
                }),
            Action::make('close')->label('Close')->color('gray')->requiresConfirmation()->visible(fn (Ticket $record) => $record->status !== 'closed')
                ->action(fn (Ticket $record) => app(CaseReview::class)->setTicketStatus(Filament::auth()->user(), $record->id, 'closed')),
            Action::make('reopen')->label('Reopen')->requiresConfirmation()->visible(fn (Ticket $record) => $record->status === 'closed')
                ->action(fn (Ticket $record) => app(CaseReview::class)->setTicketStatus(Filament::auth()->user(), $record->id, 'open')),
        ])->emptyStateHeading('No tickets in this queue');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewTickets::route('/')];
    }
}
