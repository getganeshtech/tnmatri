<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\EventBookingResource;
use App\Filament\Resources\LeadResource;
use App\Filament\Resources\OfflineOrderResource;
use App\Filament\Resources\OrderLedgerResource;
use App\Filament\Resources\PhotoResource;
use App\Filament\Resources\ProfileDirectoryResource;
use App\Filament\Resources\ProfileResource;
use App\Filament\Resources\ReportResource;
use App\Filament\Resources\TicketResource;
use App\Filament\StaffUser;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class BrandOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    protected static ?bool $isLazyLoaded = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Live overview and work queues';

    protected ?string $description = 'Select a count to open the related list.';

    protected function getStats(): array
    {
        $staff = Filament::auth()->user();
        if (! $staff instanceof StaffUser || ! $staff->active) {
            return [];
        }
        $brand = $staff->brand_id;
        $stats = [];
        if ($staff->allows('brand_admin', 'moderator')) {
            $stats[] = Stat::make('Approved profiles', DB::table('profiles')->where('brand_id', $brand)->where('status', 'approved')->count())
                ->icon('heroicon-o-users')->url(ProfileDirectoryResource::getUrl(parameters: ['tableFilters' => ['status' => ['value' => 'approved']]]));
            $stats[] = Stat::make('Profiles awaiting review', DB::table('profiles')->where('brand_id', $brand)->where('status', 'pending')->count())
                ->icon('heroicon-o-clipboard-document-check')->color('warning')->url(ProfileResource::getUrl());
            $stats[] = Stat::make('Photos awaiting review', DB::table('profile_photos')->where('brand_id', $brand)->where('visibility', 'members')->where('status', 'pending')->count())
                ->icon('heroicon-o-photo')->url(PhotoResource::getUrl());
            $stats[] = Stat::make('Open safety reports', DB::table('reports')->where('brand_id', $brand)->where('status', 'open')->count())
                ->icon('heroicon-o-shield-exclamation')->color('danger')->url(ReportResource::getUrl());
        }
        if ($staff->allows('brand_admin', 'finance')) {
            $stats[] = Stat::make('Pending offline payments', DB::table('orders')->where('brand_id', $brand)->where('method', 'offline')->where('status', 'pending')->count())
                ->icon('heroicon-o-banknotes')->color('warning')->url(OfflineOrderResource::getUrl());
            $total = DB::table('orders')->where('brand_id', $brand)->where('status', 'paid')->sum('amount_minor');
            $stats[] = Stat::make('Verified gross sales', '₹'.number_format($total / 100, 2))
                ->description('All-time paid orders')->icon('heroicon-o-chart-bar')->color('success')->url(OrderLedgerResource::getUrl());
        }
        if ($staff->allows('brand_admin', 'support')) {
            $stats[] = Stat::make('Open support tickets', DB::table('support_tickets')->where('brand_id', $brand)->where('status', 'open')->count())
                ->icon('heroicon-o-lifebuoy')->url(TicketResource::getUrl());
            $events = DB::table('event_bookings')->where('brand_id', $brand);
            $stats[] = Stat::make('New event enquiries', (clone $events)->where('status', 'new')->count())
                ->icon('heroicon-o-inbox-arrow-down')->url(EventBookingResource::getUrl(parameters: ['tableFilters' => ['status' => ['value' => 'new']]]));
            $stats[] = Stat::make('Upcoming bookings', $events->where('status', 'booked')->where('event_date', '>=', now('Asia/Kolkata')->toDateString())->count())
                ->icon('heroicon-o-calendar-days')->color('success')->url(EventBookingResource::getUrl(parameters: ['tableFilters' => ['upcoming' => ['isActive' => true]]]));
        }
        if ($staff->allows('brand_admin', 'relationship_manager')) {
            $leads = DB::table('leads')->where('brand_id', $brand)->whereNotNull('consent_at')->where('status', '!=', 'closed');
            if ($staff->allows('relationship_manager')) {
                $leads->where('assigned_to', $staff->id);
            }
            $stats[] = Stat::make('Open assisted requests', $leads->count())
                ->icon('heroicon-o-heart')->url(LeadResource::getUrl());
        }

        return $stats;
    }
}
