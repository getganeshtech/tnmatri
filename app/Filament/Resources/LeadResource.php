<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeadResource\Pages\ManageLeads;
use App\Filament\StaffUser;
use App\Modules\CRM\Lead;
use App\Modules\CRM\LeadManagement;
use App\Modules\Search\ProfileDiscovery;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeadResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Client services';

    protected static ?string $model = Lead::class;

    protected static ?string $navigationLabel = 'Assisted matchmaking';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'relationship_manager');
    }

    public static function getEloquentQuery(): Builder
    {
        $staff = Filament::auth()->user();
        $query = parent::getEloquentQuery()->where('brand_id', $staff?->brand_id ?? 0)->whereNotNull('consent_at');
        if (! $staff?->allows('brand_admin')) {
            $query->where('assigned_to', $staff?->id ?? 0);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('public_id')->label('Request')->searchable(),
            TextColumn::make('member.email')->label('Consented contact'),
            TextColumn::make('status')->badge(),
            TextColumn::make('manager.name')->label('Relationship manager'),
            TextColumn::make('consent_at')->dateTime()->label('Consent recorded'),
        ])->defaultSort('created_at')->recordActions([
            Action::make('assign')->label('Assign')
                ->visible(fn () => Filament::auth()->user()?->allows('brand_admin'))
                ->schema([Select::make('manager')->label('Relationship manager')->required()
                    ->options(fn () => StaffUser::query()->where('brand_id', Filament::auth()->user()->brand_id)
                        ->where('active', true)->where('role', 'relationship_manager')->pluck('name', 'id'))])
                ->action(function (Lead $record, array $data): void {
                    app(LeadManagement::class)->assign(Filament::auth()->user(), $record->id, (int) $data['manager']);
                    Notification::make()->title('Assignment saved')->success()->send();
                }),
            Action::make('followUp')->label('Log follow-up')->schema([
                Select::make('status')->options(['contacted' => 'Contacted', 'follow_up' => 'Follow-up', 'offer' => 'Offer', 'closed' => 'Closed'])->required(),
                Textarea::make('note')->required()->maxLength(1500),
            ])->action(function (Lead $record, array $data): void {
                app(LeadManagement::class)->followUp(Filament::auth()->user(), $record->id, $data['status'], $data['note']);
                Notification::make()->title('Follow-up recorded')->success()->send();
            }),
            Action::make('curate')->label('Suggest profile')->schema([
                TextInput::make('profile')->label('Public profile ID')->required()->maxLength(26),
            ])->action(function (Lead $record, array $data): void {
                app(LeadManagement::class)->curate(Filament::auth()->user(), $record->id, $data['profile'], app(ProfileDiscovery::class));
                Notification::make()->title('Profile added to member recommendations')->success()->send();
            }),
        ])->emptyStateHeading('No assisted matchmaking requests');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
