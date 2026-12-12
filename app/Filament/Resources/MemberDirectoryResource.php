<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MemberDirectoryResource\Pages\ListMembers;
use App\Filament\MemberDirectoryExport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MemberDirectoryResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $shouldRegisterNavigation = false;

    private const STATUSES = ['none' => 'No profile', 'draft' => 'Draft', 'pending' => 'Awaiting review', 'approved' => 'Approved',
        'rejected' => 'Returned', 'deactivated' => 'Deactivated', 'suspended' => 'Suspended', 'blocked' => 'Blocked', 'deleted' => 'Deleted'];

    public static function canViewAny(): bool
    {
        return ProfileDirectoryResource::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('users.brand_id', Filament::auth()->user()?->brand_id ?? 0)->with('profile');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('profile.profile_code')->label('Profile ID')->searchable()->placeholder('Not assigned')
                ->url(fn (User $record) => $record->profile?->profile_code ? ProfileDirectoryResource::getUrl('view', ['record' => $record->profile->profile_code]) : null),
            TextColumn::make('profile.display_name')->label('Name')->searchable()->placeholder('Not submitted'),
            TextColumn::make('profile.gender')->badge(),
            TextColumn::make('profile.city')->searchable(),
            TextColumn::make('category')->label('Profile status')->state(fn (User $record) => self::STATUSES[$record->profile?->status ?? 'none']),
            TextColumn::make('created_at')->label('Joined (IST)')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('status')->label('Profile status')->options(self::STATUSES)
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    null, '' => $query,
                    'none' => $query->doesntHave('profile'),
                    default => $query->whereRelation('profile', 'status', $data['value']),
                }),
            SelectFilter::make('gender')->options(['man' => 'Man', 'woman' => 'Woman', 'nonbinary' => 'Nonbinary', 'undisclosed' => 'Undisclosed'])
                ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null), fn ($q) => $q->whereRelation('profile', 'gender', $data['value']))),
            SelectFilter::make('city')->options(fn () => \App\Modules\Profile\Profile::where('brand_id', Filament::auth()->user()?->brand_id ?? 0)
                ->whereNotNull('city')->where('city', '<>', '')->distinct()->orderBy('city')->pluck('city', 'city')->all())
                ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null), fn ($q) => $q->whereRelation('profile', 'city', $data['value']))),
        ])->headerActions([
            Action::make('export')->label('Export filtered Excel')->action(function (ListMembers $livewire) {
                abort_unless(self::canViewAny(), 403);

                return MemberDirectoryExport::download($livewire->getFilteredSortedTableQuery(), Filament::auth()->user(), self::STATUSES);
            }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMembers::route('/')];
    }
}
