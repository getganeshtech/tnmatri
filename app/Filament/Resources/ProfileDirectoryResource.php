<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProfileDirectoryResource\Pages\EditProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\CreateProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\ListProfiles;
use App\Filament\Resources\ProfileDirectoryResource\Pages\PoruthamProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\PrintProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\ViewProfile;
use App\Filament\StaffUser;
use App\Modules\Profile\Profile;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ProfileDirectoryResource extends Resource
{
    protected static ?string $model = Profile::class;

    protected static ?string $slug = 'profile-directory';

    protected static ?string $navigationLabel = 'Profile directory';

    protected static ?string $recordTitleAttribute = 'profile_code';
    protected static ?string $recordRouteKeyName = 'profile_code';

    protected static int $globalSearchResultsLimit = 8;

    protected static string|\UnitEnum|null $navigationGroup = 'Members & safety';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'moderator');
    }

    public static function canCreate(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0);
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny() && (int) $record->brand_id === (int) Filament::auth()->user()->brand_id;
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && $record->status !== 'deleted'
            && (int) $record->brand_id === (int) Filament::auth()->user()->brand_id;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Personal details')->columns(2)->schema([
                TextInput::make('display_name')->label('Display name')->maxLength(50)->required(fn (string $operation) => $operation === 'create'),
                DatePicker::make('date_of_birth')->label('Date of birth')->displayFormat('d M Y')->format(fn (string $operation) => $operation === 'create' ? 'Y-m-d' : 'd M Y')->minDate('1900-01-01')->required(fn (string $operation) => $operation === 'create'),
                Select::make('gender')->options(['woman' => 'Woman', 'man' => 'Man', 'nonbinary' => 'Non-binary', 'undisclosed' => 'Prefer not to say'])->native(false)->required(fn (string $operation) => $operation === 'create'),
                Select::make('marriage_status')->label('Marital status')->options(['Never married' => 'Never married', 'Divorced' => 'Divorced', 'Widowed' => 'Widowed', 'Separated' => 'Separated'])->native(false),
            ]),
            Section::make('Language and community')->columns(2)->schema([
                TextInput::make('mother_tongue')->label('Mother tongue')->maxLength(60),
                TextInput::make('religion')->maxLength(80),
                TextInput::make('community')->maxLength(80),
                TextInput::make('sub_community')->label('Sub Community')->maxLength(80),
            ]),
            Section::make('Location and career')->columns(2)->schema([
                TextInput::make('city')->maxLength(80)->required(),
                TextInput::make('education')->maxLength(100),
                TextInput::make('occupation')->maxLength(100),
                Select::make('diet')->label('Diet')->options(['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'nonvegetarian' => 'Non-vegetarian'])->native(false),
            ]),
            Section::make('Family and lifestyle')->schema([
                TextInput::make('father_name')->label('Father’s name')->maxLength(80),
                TextInput::make('mother_name')->label('Mother’s name')->maxLength(80),
                Textarea::make('brothers')->rows(2)->maxLength(160)->formatStateUsing(fn (?string $state) => self::titleCase($state))
                    ->helperText('Use a readable label such as One Elder or One Younger.'),
                Textarea::make('sisters')->rows(2)->maxLength(160)->formatStateUsing(fn (?string $state) => self::titleCase($state))
                    ->helperText('Use a readable label such as One Elder or One Younger.'),
                Textarea::make('family_summary')->label('Family background')->rows(2)->maxLength(500)->formatStateUsing(fn (?string $state) => self::titleCase($state)),
                Textarea::make('lifestyle_summary')->label('Lifestyle')->rows(2)->maxLength(500)->formatStateUsing(fn (?string $state) => self::titleCase($state)),
                Textarea::make('interests')->rows(2)->maxLength(200)->formatStateUsing(fn (?string $state) => self::titleCase($state))
                    ->helperText('Separate interests with commas, for example Travel, Volunteering.'),
            ])->columns(2),
            Section::make('Birth details')->columns(2)->schema([
                TimePicker::make('birth_time')->seconds(false),
                TextInput::make('birth_city')->label('Birth city')->maxLength(80),
                Select::make('nakshatra')->label('Star (Nakshatra)')->options(\App\Modules\Matchmaking\BirthOptions::STARS),
                Select::make('rasi')->label('Rasi')->options(\App\Modules\Matchmaking\BirthOptions::RASIS),
                Select::make('nakshatra_pada')->label('Padham')->options(\App\Modules\Matchmaking\BirthOptions::PADAMS),
            ]),
        ]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['profile_code', 'public_id', 'display_name'];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl('view', ['record' => $record->profile_code]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('profile_code')->label('Profile ID')->searchable(['profile_code', 'public_id'])
                ->url(fn (Profile $record) => static::getUrl('view', ['record' => $record->profile_code]))->color('primary'),
            TextColumn::make('display_name')->label('Profile name')->searchable()->placeholder('Not submitted'),
            TextColumn::make('city')->searchable(),
            TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state)),
            IconColumn::make('discoverable')->label('Discoverable')->boolean()
                ->state(fn (Profile $record) => $record->status === 'approved' && $record->discoverable),
            TextColumn::make('created_at')->label('Created')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('status')->options([
                'draft' => 'Draft', 'pending' => 'Awaiting review', 'approved' => 'Approved',
                'rejected' => 'Returned', 'deactivated' => 'Deactivated', 'suspended' => 'Suspended',
                'blocked' => 'Blocked', 'deleted' => 'Deleted',
            ]),
        ])->recordActions([ProfileActions::openMemberAccount(), ProfileActions::menu()], RecordActionsPosition::AfterCells)
            ->emptyStateHeading('No profiles match these filters');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfiles::route('/'),
            'create' => CreateProfile::route('/create'),
            'view' => ViewProfile::route('/{record}'),
            'edit' => EditProfile::route('/{record}/edit'),
            'print' => PrintProfile::route('/{record}/print'),
            'porutham' => PoruthamProfile::route('/{record}/porutham'),
        ];
    }

    private static function titleCase(?string $state): ?string
    {
        if (blank($state)) {
            return $state;
        }

        return collect(explode(',', $state))
            ->map(fn (string $part) => \Illuminate\Support\Str::headline(trim($part)))
            ->implode(', ');
    }
}
