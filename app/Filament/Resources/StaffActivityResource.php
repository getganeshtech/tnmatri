<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StaffActivityResource\Pages\ListStaffActivity;
use App\Filament\StaffActivity;
use App\Filament\StaffUser;
use App\Modules\Profile\Profile;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class StaffActivityResource extends Resource
{
    protected static ?string $model = StaffActivity::class;

    protected static ?string $slug = 'staff-activity';

    protected static ?string $navigationLabel = 'Staff activity';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('audit_logs.brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('action')->label('Action')->searchable()
                ->formatStateUsing(fn (string $state) => Str::headline(str_replace('.', ' ', $state))),
            TextColumn::make('actor.name')->label('Staff member'),
            TextColumn::make('subject_public_id')->label('Reference')->searchable()
                ->formatStateUsing(fn (?string $state): string => $state
                    ? (Profile::query()->where('public_id', $state)->value('profile_code') ?? $state)
                    : '—')
                ->copyable()
                ->copyableState(fn (?string $state): string => $state
                    ? (Profile::query()->where('public_id', $state)->value('profile_code') ?? $state)
                    : ''),
            TextColumn::make('created_at')->label('Time (IST)')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('id', 'desc')->emptyStateHeading('No staff activity recorded');
    }

    public static function getPages(): array
    {
        return ['index' => ListStaffActivity::route('/')];
    }
}
