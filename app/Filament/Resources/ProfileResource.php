<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProfileResource\Pages\ReviewProfiles;
use App\Filament\StaffUser;
use App\Filament\ProfilePurchases;
use App\Modules\Profile\Profile;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProfileResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Members & safety';

    protected static ?string $model = Profile::class;

    protected static ?string $navigationLabel = 'Profile review';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('moderator', 'brand_admin');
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

        return parent::getEloquentQuery()->where('brand_id', $staff?->brand_id ?? 0)->where('status', 'pending');
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(ProfilePurchases::withMembership(...))->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('profile_code')->label('Profile ID')->searchable(['profile_code', 'public_id'])
                ->url(fn (Profile $record) => ProfileDirectoryResource::getUrl('view', ['record' => $record->profile_code]))->color('primary'),
            TextColumn::make('display_name')->searchable(),
            TextColumn::make('city'),
            TextColumn::make('reviewed_at')->label('Review')->badge()
                ->state(fn (Profile $record) => $record->reviewed_at ? 'Reviewed' : 'Awaiting review')
                ->color(fn (Profile $record) => $record->reviewed_at ? 'success' : 'warning'),
            TextColumn::make('submitted_at')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
            TextColumn::make('membership_name')->label('Package')->placeholder('Free'),
            TextColumn::make('membership_status')->label('Package status')->badge()
                ->state(fn (Profile $record) => ProfilePurchases::status($record->membership_start, $record->membership_expiry))
                ->color(fn (string $state) => match ($state) { 'Active' => 'success', 'Scheduled' => 'info', 'Expired' => 'warning', default => 'gray' }),
            TextColumn::make('membership_expiry')->label('Expiry (IST)')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata')->placeholder('—'),
        ])->defaultSort('submitted_at')->recordActions(ProfileActions::menu(reviewQueue: true), RecordActionsPosition::AfterCells)
            ->recordActionsColumnLabel('Actions')
            ->emptyStateHeading('No profiles awaiting review');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewProfiles::route('/')];
    }
}
