<?php

namespace App\Filament\Pages;

use App\Filament\Resources\EventBookingResource;
use App\Filament\Resources\HeroBannerResource;
use App\Filament\Resources\OfflineOrderResource;
use App\Filament\Resources\ProfileResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class OperationsDashboard extends Dashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Operations dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label('Chart period (IST)')->options([
                7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days',
            ])->default(30)->selectablePlaceholder(false),
        ]);
    }

    public function getColumns(): array
    {
        return ['md' => 2, '2xl' => 3];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reviewProfiles')->label('Review profiles')->color('gray')->icon('heroicon-o-clipboard-document-check')
                ->visible(ProfileResource::canViewAny())->url(ProfileResource::getUrl()),
            Action::make('reviewPayments')->label('Review payments')->color('gray')->icon('heroicon-o-banknotes')
                ->visible(OfflineOrderResource::canViewAny())->url(OfflineOrderResource::getUrl()),
            Action::make('eventBookings')->label('Event bookings')->color('gray')->icon('heroicon-o-calendar-days')
                ->visible(EventBookingResource::canViewAny())->url(EventBookingResource::getUrl()),
            Action::make('editHomepage')->label('Edit homepage banners')->icon('heroicon-o-photo')
                ->visible(HeroBannerResource::canViewAny())->url(HeroBannerResource::getUrl()),
        ];
    }
}
