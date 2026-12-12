<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StaffUserResource\Pages\ManageStaffUsers;
use App\Filament\StaffUser;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use SensitiveParameter;

class StaffUserResource extends Resource
{
    private const STAFF_ROLES = [
        'moderator' => 'Moderator',
        'finance' => 'Finance',
        'support' => 'Support',
        'relationship_manager' => 'Relationship manager',
    ];

    protected static ?string $model = StaffUser::class;

    protected static ?string $slug = 'staff';

    protected static ?string $navigationLabel = 'Staff management';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        $staff = Filament::auth()->user();

        return static::canViewAny()
            && $staff instanceof StaffUser
            && $record instanceof StaffUser
            && (int) $record->brand_id === (int) $staff->brand_id
            && (int) $record->id !== (int) $staff->id
            && $record->role !== 'brand_admin';
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('email')->email()->required()->maxLength(190)->unique(ignoreRecord: true),
            Select::make('role')->options(self::STAFF_ROLES)->required()
                ->rules(['in:moderator,finance,support,relationship_manager'])->native(false),
            Toggle::make('active')->label('Sign-in enabled')->default(true)
                ->helperText('Disable access without deleting staff history.'),
            TextInput::make('password')->label('Set password')->password()->autocomplete('new-password')
                ->helperText('Use 14 to 72 printable ASCII characters. Leave blank when editing to keep the current password.')
                ->rules(['nullable', 'regex:/\A[\x20-\x7E]{14,72}\z/'])
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (#[SensitiveParameter] $state): bool => filled($state))
                ->afterStateHydrated(fn (TextInput $component) => $component->state(null)),
            TextInput::make('password_confirmation')->label('Confirm password')->password()
                ->autocomplete('new-password')->dehydrated(false)->same('password')
                ->required(fn (string $operation, Get $get): bool => $operation === 'create' || filled($get('password'))),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('role')->badge()
                ->formatStateUsing(fn (string $state): string => Str::headline(str_replace('_', ' ', $state))),
            IconColumn::make('active')->label('Sign-in enabled')->boolean(),
            TextColumn::make('created_at')->label('Added')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('name')->recordActions([
            EditAction::make()->label('Manage staff')
                ->visible(fn (StaffUser $record): bool => static::canEdit($record))
                ->mutateRecordDataUsing(function (array $data): array {
                    $data['password'] = null;
                    $data['password_confirmation'] = null;

                    return $data;
                })
                ->using(function (array $data, StaffUser $record): StaffUser {
                    abort_unless(static::canEdit($record), 403);
                    $data['brand_id'] = $record->brand_id;
                    $record->update($data);

                    return $record;
                }),
        ])->emptyStateHeading('No staff members for this brand');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaffUsers::route('/')];
    }
}
