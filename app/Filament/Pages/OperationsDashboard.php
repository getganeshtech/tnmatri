<?php

namespace App\Filament\Pages;

use App\Filament\Resources\EventBookingResource;
use App\Filament\Resources\HeroBannerResource;
use App\Filament\Resources\OfflineOrderResource;
use App\Filament\Resources\ProfileResource;
use App\Filament\Widgets\BrandOverview;
use App\Filament\Widgets\OperationsChart;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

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
            ])->default(30)->selectablePlaceholder(false)->extraFieldWrapperAttributes(['class' => 'operations-period']),
        ]);
    }

    public function getColumns(): array
    {
        return ['lg' => 2, '2xl' => 3];
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'operations-dashboard'];
    }

    public function content(Schema $schema): Schema
    {
        $charts = [];
        $otherWidgets = [];
        foreach ($this->filterVisibleWidgets($this->getWidgets()) as $widget) {
            $class = $this->normalizeWidgetClass($widget);
            if (is_subclass_of($class, OperationsChart::class)) {
                $charts[] = $widget;
            } elseif ($class !== BrandOverview::class) {
                $otherWidgets[] = $widget;
            }
        }

        return $schema->components([
            ...$this->getWidgetsSchemaComponents([BrandOverview::class]),
            ...($charts ? [Section::make('Activity Trends')->extraAttributes(['class' => 'operations-trends'])->schema([
                $this->getFiltersFormContentComponent(),
                Grid::make($this->getColumns())->schema($this->getWidgetsSchemaComponents($charts)),
            ])] : []),
            ...$this->getWidgetsSchemaComponents($otherWidgets),
        ]);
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
