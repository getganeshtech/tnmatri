<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OfflineOrderResource\Pages\ReviewOrders;
use App\Filament\StaffUser;
use App\Modules\Payment\OfflineReview;
use App\Modules\Payment\Order;
use App\Modules\Subscription\Entitlements;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class OfflineOrderResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Commerce';

    protected static ?string $model = Order::class;

    protected static ?string $navigationLabel = 'Offline payments';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('finance');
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
            TextColumn::make('public_id')->label('Order number')->searchable(),
            TextColumn::make('product_name')->label('Product'),
            TextColumn::make('amount_minor')->label('Amount')->money('INR', divideBy: 100),
            TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
        ])->defaultSort('created_at')->recordActions([
            self::decision('Verify and approve', 'paid', 'success'),
            self::decision('Reject', 'rejected', 'danger'),
        ])->emptyStateHeading('No offline payments awaiting review');
    }

    private static function decision(string $label, string $status, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->modalDescription(function (Order $record): string {
                abort_unless(self::canViewAny(), 403);
                $reference = DB::table('payments')->where('order_id', $record->id)->value('reference');
                $amount = number_format($record->amount_minor / 100, 2);

                return 'Check your bank statement for INR '.$amount.' with the submitted reference '.($reference ? Crypt::decryptString($reference) : 'unavailable').'.';
            })
            ->action(function (Order $record) use ($status): void {
                app(OfflineReview::class)->decide(Filament::auth()->user(), $record->id, $status, app(Entitlements::class));
                Notification::make()->title('Payment decision saved')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ReviewOrders::route('/')];
    }
}
