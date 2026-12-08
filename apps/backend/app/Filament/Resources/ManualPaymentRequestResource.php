<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ManualPaymentRequestResource\Pages\ListManualPaymentRequests;
use App\Filament\StaffUser;
use App\Modules\Payment\ManualPaymentRequests;
use App\Modules\Payment\Order;
use App\Modules\Subscription\Entitlements;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ManualPaymentRequestResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'boost-requests';

    protected static ?string $navigationLabel = 'Offline payment requests';

    protected static ?string $pluralModelLabel = 'Offline payment requests';

    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'finance');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('orders.brand_id', Filament::auth()->user()?->brand_id ?? 0)
            ->whereIn('orders.method', ManualPaymentRequests::METHODS)
            ->with(['user:id', 'user.profile:id,user_id,brand_id,profile_code,display_name'])
            ->addSelect(['orders.*', 'boost_ends_at' => DB::table('boost_orders')->select('ends_at')->whereColumn('order_id', 'orders.id')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('user.profile.profile_code')->label('Profile ID')->searchable()
                ->url(fn (Order $record) => $record->user?->profile && ProfileDirectoryResource::canView($record->user->profile)
                    ? ProfileDirectoryResource::getUrl('view', ['record' => $record->user->profile->profile_code]) : null)
                ->copyable(fn () => ! ProfileDirectoryResource::canViewAny()),
            TextColumn::make('user.profile.display_name')->label('Member')->searchable(),
            TextColumn::make('kind')->label('Type')->formatStateUsing(fn (string $state) => ucfirst($state)),
            TextColumn::make('product_name')->label('Plan or package'),
            TextColumn::make('amount_minor')->label('Amount')->money('INR', divideBy: 100),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state, Order $record) => match ($state) {
                'pending' => 'Awaiting verification',
                'paid' => $record->kind === 'membership' ? 'Verified' : ($record->boost_ends_at > now()->toDateTimeString() ? 'Active' : 'Expired'),
                default => ucfirst($state),
            })->color(fn (string $state) => $state === 'pending' ? 'warning' : 'success'),
            TextColumn::make('public_id')->label('Request ID')->searchable()->copyable(),
            TextColumn::make('created_at')->label('Requested')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('kind')->label('Type')->options(['membership' => 'Membership', 'boost' => 'Boost']),
        ])->recordActions([
            Action::make('activate')->label('Verify & activate')->color('success')
                ->visible(fn (Order $record) => $record->status === 'pending')
                ->modalDescription(fn (Order $record) => 'Confirm receipt of INR '.number_format($record->amount_minor / 100, 2).' before activating '.$record->product_name.'.'
                    .($record->kind === 'membership' ? ' The new term starts immediately and replaces any current membership and unused credits.' : ''))
                ->modalSubmitActionLabel('Verify and activate')
                ->schema([
                    TextInput::make('reference')->label('Payment reference')->required()->maxLength(80),
                    Select::make('payment_mode')->options(ManualPaymentRequests::MODES)->required(),
                    TextInput::make('transaction_number')->label('Transaction or receipt number')
                        ->required()->maxLength(80)->regex('/\A[A-Za-z0-9 .\/-]+\z/'),
                    DatePicker::make('transaction_date')->label('Payment date (IST)')->required()->maxDate(fn () => now('Asia/Kolkata')->toDateString()),
                ])
                ->action(function (Order $record, array $data): void {
                    app(ManualPaymentRequests::class)->activate(Filament::auth()->user(), $record->id, $data, app(Entitlements::class));
                    Notification::make()->title(ucfirst($record->kind).' activated')->success()->send();
                }),
        ], RecordActionsPosition::BeforeCells)->emptyStateHeading('No offline payment requests yet');
    }

    public static function getPages(): array
    {
        return ['index' => ListManualPaymentRequests::route('/')];
    }
}
