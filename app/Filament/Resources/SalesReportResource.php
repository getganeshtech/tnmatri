<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesReportResource\Pages\ListSales;
use App\Filament\XlsxDownload;
use App\Modules\Payment\Order;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesReportResource extends OrderLedgerResource
{
    private const EXPIRY_SQL = "CASE orders.kind
        WHEN 'membership' THEN (SELECT ends_at FROM subscriptions WHERE subscriptions.order_id = orders.id)
        WHEN 'boost' THEN (SELECT ends_at FROM boost_orders WHERE boost_orders.order_id = orders.id)
        END";

    protected static ?string $slug = 'sales-report';

    protected static ?string $navigationLabel = 'Sales report';

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    public static function getGloballySearchableAttributes(): array
    {
        return [];
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('orders.status', 'paid')->with('user.profile')
            ->select('orders.*')->selectRaw(self::EXPIRY_SQL.' AS package_expiry')->withCasts(['package_expiry' => 'datetime']))
            ->striped()->defaultSort('paid_at', 'desc')->columns([
                TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
                TextColumn::make('request_number')->label('Request ID')->state(fn (Order $order) => $order->requestNumber())
                    ->searchable(query: Order::searchRequest(...)),
                TextColumn::make('user.profile.display_name')->label('Profile name')->searchable()->placeholder('Not provided'),
                TextColumn::make('product_name')->label('Package')->searchable(),
                TextColumn::make('kind')->label('Type')->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('method')->label('Payment method')->badge(),
                TextColumn::make('amount_minor')->label('Verified amount')->money('INR', divideBy: 100)->sortable()
                    ->summarize(Sum::make()->label('Gross verified sales')->money('INR', divideBy: 100)),
                TextColumn::make('paid_at')->label('Paid at (IST)')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
                TextColumn::make('package_expiry')->label('Expiry Date & Time (IST)')->dateTime(timezone: 'Asia/Kolkata')
                    ->placeholder('—')->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('package_expiry', $direction)),
            ])->filters([
                SelectFilter::make('kind')->options(['membership' => 'Membership', 'boost' => 'Boost', 'astrology' => 'Astrology']),
                SelectFilter::make('method')->options(['offline' => 'UPI / offline', 'cashfree' => 'Cashfree', 'manual_boost' => 'Manual boost', 'manual_membership' => 'Manual membership']),
                Filter::make('payment_date')->schema([DatePicker::make('from'), DatePicker::make('to')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn ($q, $date) => $q->where('paid_at', '>=', CarbonImmutable::parse($date, 'Asia/Kolkata')->startOfDay()->utc()))
                        ->when($data['to'] ?? null, fn ($q, $date) => $q->where('paid_at', '<', CarbonImmutable::parse($date, 'Asia/Kolkata')->startOfDay()->addDay()->utc()))),
            ])->headerActions([
                Action::make('export')->label('Export filtered Excel')->icon('heroicon-o-arrow-down-tray')
                    ->action(function (ListSales $livewire) {
                        abort_unless(static::canViewAny(), 403);

                        return XlsxDownload::make('sales-report', ['Request', 'Profile name', 'Package', 'Type', 'Method', 'Amount (INR)', 'Paid at (IST)', 'Expiry Date & Time (IST)'],
                            $livewire->getFilteredSortedTableQuery()->lazy(), fn (Order $order) => [
                                $order->requestNumber(), $order->user?->profile?->display_name, $order->product_name, $order->kind, $order->method, $order->amount_minor / 100,
                                $order->paid_at?->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'),
                                $order->package_expiry?->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'),
                            ]);
                    }),
            ])->emptyStateHeading('No verified payments match these filters');
    }

    public static function getPages(): array
    {
        return ['index' => ListSales::route('/')];
    }
}
