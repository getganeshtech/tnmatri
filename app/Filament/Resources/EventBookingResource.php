<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EventBookingResource\Pages\ManageEventBookings;
use App\Modules\Events\BookingWorkflow;
use App\Modules\Events\EventBooking;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EventBookingResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Client services';

    protected static ?string $model = EventBooking::class;

    protected static ?string $navigationLabel = 'Event bookings';

    protected static ?string $recordTitleAttribute = 'public_id';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Event and contact details')->schema([
                TextInput::make('contact_name')->disabled(),
                TextInput::make('contact_phone')->disabled(),
                TextInput::make('alternate_phone')->label('Alternate mobile number')->disabled(),
                TextInput::make('contact_email')->disabled(),
                Textarea::make('contact_address')->label('Contact address')->rows(2)->columnSpanFull()->disabled(),
                Select::make('kind')->label('Event type')->options(EventBooking::KINDS)->disabled(),
                TextInput::make('city')->disabled(),
                Select::make('venue_status')->options(EventBooking::VENUE_STATUSES)->disabled(),
                TextInput::make('venue')->disabled(),
                TextInput::make('guest_count')->disabled(),
                TextInput::make('budget_rupees')->label('Requested budget')->prefix('₹')->disabled(),
                CheckboxList::make('services')->options(EventBooking::SERVICES)->columns(2)->columnSpanFull()->disabled(),
                Textarea::make('request_notes')->label('Customer notes')->columnSpanFull()->disabled(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Quotation and booking')->schema([
                Select::make('status')->options(fn (EventBooking $record): array => array_intersect_key(
                    EventBooking::STATUSES, array_flip([$record->status, ...$record->nextStatuses()]),
                ))->required()->live(),
                DatePicker::make('event_date')->label('Event date')->required(fn (Get $get): bool => in_array($get('status'), ['booked', 'completed'], true)),
                TextInput::make('quote_rupees')->label('Quoted amount')->prefix('₹')->integer()->minValue(1)->maxValue(100000000)
                    ->required(fn (Get $get): bool => in_array($get('status'), ['quoted', 'booked', 'completed'], true)),
                Textarea::make('quote_notes')->label('Quote details and booking notes')->maxLength(3000)->rows(3)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('public_id')->label('Reference')->searchable()->copyable(),
            TextColumn::make('kind')->label('Event')->formatStateUsing(fn (string $state): string => EventBooking::KINDS[$state]),
            TextColumn::make('city')->searchable(),
            TextColumn::make('event_date')->date()->sortable()->placeholder('Flexible'),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => EventBooking::STATUSES[$state])
                ->color(fn (string $state): string => match ($state) {
                    'quoted', 'in_review' => 'info', 'approved', 'booked', 'completed' => 'success',
                    'rejected', 'cancelled' => 'danger', default => 'warning',
                }),
            TextColumn::make('quote_rupees')->label('Quote')->money('INR')->placeholder('—'),
            TextColumn::make('created_at')->label('Enquired')->dateTime()->sortable(),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('status')->options(EventBooking::STATUSES),
            SelectFilter::make('kind')->label('Event type')->options(EventBooking::KINDS),
            Filter::make('event_window')->schema([DatePicker::make('from'), DatePicker::make('to')])
                ->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($query, $day) => $query->where('event_date', '>=', $day))
                    ->when($data['to'] ?? null, fn ($query, $day) => $query->where('event_date', '<=', $day))),
            Filter::make('upcoming')->label('Upcoming confirmed bookings')->query(fn (Builder $query) => $query
                ->where('status', 'booked')->where('event_date', '>=', now('Asia/Kolkata')->toDateString())),
        ])->recordActions(ActionGroup::make([
            ViewAction::make()->label('View enquiry'),
            EditAction::make()->label('Manage booking')->using(fn (EventBooking $record, array $data): EventBooking => app(BookingWorkflow::class)->update(Filament::auth()->user(), $record, $data)),
            Action::make('quote')->label('Prepare quotation')->visible(fn (EventBooking $record) => in_array('quoted', $record->nextStatuses(), true))
                ->fillForm(fn (EventBooking $record) => $record->only(['quote_rupees', 'quote_notes']))
                ->schema([
                    TextInput::make('quote_rupees')->label('Quoted amount')->prefix('₹')->required()->integer()->minValue(1)->maxValue(100000000),
                    Textarea::make('quote_notes')->label('Scope and terms')->maxLength(3000),
                ])->action(function (EventBooking $record, array $data): void {
                    app(BookingWorkflow::class)->update(Filament::auth()->user(), $record, $data + ['status' => 'quoted']);
                    Notification::make()->title('Quotation saved')->success()->send();
                }),
            Action::make('quote_history')->label('View quotation history')->visible(fn (EventBooking $record) => $record->quote_rupees || $record->quotations_exists)
                ->modalContent(fn (EventBooking $record) => view('filament.services.quotations', ['booking' => $record->load('quotations')]))->modalSubmitAction(false),
            Action::make('print_quote')->label('Print / save quotation')->visible(fn (EventBooking $record) => (int) $record->quote_rupees > 0)
                ->url(fn (EventBooking $record) => route('filament.moderation.events.quotation', ['reference' => $record->public_id]))->openUrlInNewTab(),
            self::statusAction('pending', 'Mark pending', 'warning'),
            self::statusAction('in_review', 'Start review', 'info'),
            self::statusAction('approved', 'Approve enquiry', 'success'),
            self::statusAction('rejected', 'Reject enquiry', 'danger'),
        ])->label('Actions')->button()->color('gray'), RecordActionsPosition::AfterCells)->modifyQueryUsing(fn (Builder $query) => $query->withExists('quotations'))
            ->emptyStateHeading('No event enquiries yet');
    }

    public function quotation(string $reference): \Illuminate\Http\Response
    {
        abort_unless(self::canViewAny(), 403);
        $booking = self::getEloquentQuery()->where('public_id', $reference)->where('quote_rupees', '>', 0)->firstOrFail();
        $brand = \App\Modules\Brand\Brand::findOrFail($booking->brand_id);

        return response()->view('filament.services.quotation-print', compact('booking', 'brand'))->header('Cache-Control', 'private, no-store');
    }

    private static function statusAction(string $status, string $label, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->visible(fn (EventBooking $record) => $record->status !== $status && in_array($status, $record->nextStatuses(), true))
            ->action(function (EventBooking $record) use ($status): void {
                app(BookingWorkflow::class)->update(Filament::auth()->user(), $record, ['status' => $status]);
                Notification::make()->title('Enquiry marked '.strtolower(EventBooking::STATUSES[$status]))->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageEventBookings::route('/')];
    }
}
