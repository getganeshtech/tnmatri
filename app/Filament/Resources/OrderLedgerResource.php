<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderLedgerResource\Pages\ListOrders;
use App\Filament\StaffUser;
use App\Modules\Payment\Order;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrderLedgerResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'order-ledger';

    protected static ?string $navigationLabel = 'Order ledger';

    protected static ?string $recordTitleAttribute = 'public_id';

    protected static int $globalSearchResultsLimit = 8;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'finance');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['public_id', 'product_name'];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl('index', ['tableSearch' => $record->public_id]);
    }

    public static function table(Table $table): Table
    {
        return $table->striped()->columns([
            TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('request_number')->label('Request ID')->state(fn (Order $record) => $record->requestNumber())
                ->searchable(query: Order::searchRequest(...))->copyable(),
            TextColumn::make('public_id')->label('Order ID')->searchable()->copyable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('product_name')->label('Product')->searchable(),
            TextColumn::make('method')->badge()->formatStateUsing(fn (string $state) => match ($state) {
                'cashfree' => 'Cashfree', 'manual_boost' => 'Manual boost', 'manual_membership' => 'Manual membership', default => ucfirst($state),
            }),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state, Order $record) => match (true) {
                $state === 'pending' && $record->method === 'offline' => 'Awaiting verification',
                default => ucfirst($state),
            })
                ->color(fn (string $state) => match ($state) {
                    'paid' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'gray',
                }),
            TextColumn::make('amount_minor')->label('Amount')->money('INR', divideBy: 100)->sortable(),
            TextColumn::make('created_at')->label('Ordered')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
            TextColumn::make('paid_at')->label('Verified at')->dateTime(timezone: 'Asia/Kolkata')->sortable()->placeholder('—'),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('kind')->label('Product type')->options(['membership' => 'Membership', 'boost' => 'Boost', 'astrology' => 'Astrology']),
            SelectFilter::make('method')->options(['offline' => 'Offline', 'manual_boost' => 'Manual boost', 'manual_membership' => 'Manual membership', 'cashfree' => 'Cashfree']),
            SelectFilter::make('status')->options(['paid' => 'Paid', 'pending' => 'Pending', 'rejected' => 'Rejected', 'expired' => 'Expired']),
        ])->recordActions([
            OfflineOrderResource::decision('Verify & activate', 'paid', 'success')->button(),
            OfflineOrderResource::receipt(),
            OfflineOrderResource::decision('Reject', 'rejected', 'danger'),
            \Filament\Actions\Action::make('review-manual')->label('Review manual request')->button()
                ->visible(fn (Order $record) => $record->status === 'pending' && in_array($record->method, \App\Modules\Payment\ManualPaymentRequests::METHODS, true))
                ->url(fn (Order $record) => ManualPaymentRequestResource::getUrl('index', ['tableSearch' => $record->requestNumber()])),
        ], RecordActionsPosition::AfterCells)->recordActionsColumnLabel('Actions')->emptyStateHeading('No orders match these filters');
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }
}
