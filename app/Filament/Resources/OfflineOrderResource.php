<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OfflineOrderResource\Pages\ReviewOrders;
use App\Filament\StaffUser;
use App\Modules\Payment\OfflineReview;
use App\Modules\Payment\Order;
use App\Modules\Payment\Orders;
use App\Modules\Subscription\Entitlements;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OfflineOrderResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'Offline payments';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows(...OfflineReview::ROLES);
    }

    public static function getNavigationBadge(): ?string
    {
        return static::canViewAny() ? (string) static::getEloquentQuery()->count() : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        $staff = Filament::auth()->user();

        return parent::getEloquentQuery()->where('brand_id', $staff?->brand_id ?? 0)
            ->where('method', 'offline')->where('status', 'pending');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('request_number')->label('Request ID')->state(fn (Order $record) => $record->requestNumber())
                ->searchable(query: Order::searchRequest(...))->copyable(),
            TextColumn::make('product_name')->label('Product'),
            TextColumn::make('amount_minor')->label('Amount')->money('INR', divideBy: 100),
            TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
        ])->defaultSort('created_at')->recordActions([
            self::receipt(),
            self::decision('Verify and approve', 'paid', 'success'),
            self::decision('Reject', 'rejected', 'danger'),
        ])->emptyStateHeading('No offline payments awaiting review');
    }

    public static function receipt(): Action
    {
        return Action::make('receipt')->label('Download screenshot')
            ->visible(fn (Order $record) => self::canViewAny() && $record->method === 'offline' && $record->status === 'pending'
                && DB::table('payments')->where('order_id', $record->id)->whereNotNull('receipt_path')->exists())
            ->action(function (Order $record) {
                abort_unless(self::canViewAny(), 403);
                $order = self::getEloquentQuery()->findOrFail($record->id);
                $path = DB::table('payments')->where('order_id', $order->id)->value('receipt_path');
                abort_unless($path && Storage::disk('local')->exists($path), 404);

                return Storage::disk('local')->download($path, null, ['Cache-Control' => 'private, no-store']);
            });
    }

    public static function decision(string $label, string $status, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->visible(fn (Order $record) => self::canViewAny() && $record->method === 'offline' && $record->status === 'pending')
            ->schema(fn (Order $record) => $status === 'paid' ? [
                Checkbox::make('verified')->label('I matched the amount and transaction reference in the merchant account')->accepted(),
                ...($record->kind === 'boost' ? [
                    Checkbox::make('start_boost')->label('Activate boost immediately')->default(true)
                        ->helperText('Clear this to let the member schedule the boost after verification.'),
                ] : []),
            ] : [])
            ->modalDescription(function (Order $record) use ($status): string {
                abort_unless(self::canViewAny(), 403);
                $order = self::getEloquentQuery()->findOrFail($record->id);
                $payment = DB::table('payments')->where('order_id', $order->id)->first();
                $reference = $payment->reference ?? null;
                $amount = number_format($record->amount_minor / 100, 2);
                $mode = Orders::UPI_APPS[$payment->upi_app ?? ''] ?? null;
                $details = $mode ? ' Submitted via '.$mode.' on '.$payment->transaction_date.'.' : '';

                $next = $status === 'paid' ? match ($order->kind) {
                    'membership' => ' Approval starts the new term immediately. A higher-priced upgrade carries forward unused time and contact and boost credits from an active term.',
                    'boost' => ' Approval unlocks the boost and issues the invoice.',
                    'astrology' => ' Approval moves the request to report preparation.',
                    default => '',
                } : '';

                return 'Check the merchant account for INR '.$amount.' with the submitted reference '.($reference ? Crypt::decryptString($reference) : 'unavailable').'.'.$details.$next;
            })
            ->action(function (Order $record, array $data) use ($status): void {
                if ($status === 'paid') {
                    \Illuminate\Support\Facades\Validator::validate($data, ['verified' => 'accepted']);
                }
                app(OfflineReview::class)->decide(Filament::auth()->user(), $record->id, $status, app(Entitlements::class), (bool) ($data['start_boost'] ?? false));
                Notification::make()->title($status === 'paid' ? 'Payment verified and invoice queued' : 'Payment rejected')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ReviewOrders::route('/')];
    }
}
