<?php

namespace App\Filament\Resources;

use App\Filament\StaffUser;
use App\Modules\CMS\EmailSubscription;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmailSubscriptionResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Website';
    protected static ?string $model = EmailSubscription::class;
    protected static ?string $navigationLabel = 'Newsletter subscribers';
    protected static ?string $slug = 'newsletter-subscribers';

    public static function canViewAny(): bool
    {
        return Filament::auth()->user() instanceof StaffUser;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('email')->label('Email address')->searchable()->copyable(),
            TextColumn::make('subscribed_at')->label('Subscribed at (IST)')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('subscribed_at', 'desc')
            ->paginated(false)
            ->emptyStateHeading('No newsletter subscribers yet');
    }

    public static function getPages(): array
    {
        return ['index' => EmailSubscriptionResource\Pages\ListEmailSubscriptions::route('/')];
    }
}
