<?php

namespace App\Filament;

use App\Filament\Pages\EditStaffProfile;
use App\Filament\Pages\MailSettingsPage;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\OtpSettingsPage;
use App\Filament\Pages\StaffLogin;
use App\Filament\Resources\EventBookingResource;
use App\Filament\Resources\EmailSubscriptionResource;
use App\Filament\Resources\HeroBannerResource;
use App\Filament\Resources\LeadResource;
use App\Filament\Resources\ManualPaymentRequestResource;
use App\Filament\Resources\OfflineOrderResource;
use App\Filament\Resources\OrderLedgerResource;
use App\Filament\Resources\PhotoResource;
use App\Filament\Resources\ProfileDirectoryResource;
use App\Filament\Resources\ProfileDirectoryResource\Pages\PrintProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\ViewProfile;
use App\Filament\Resources\ProfileResource;
use App\Filament\Resources\ReportResource;
use App\Filament\Resources\StaffActivityResource;
use App\Filament\Resources\StaffUserResource;
use App\Filament\Resources\TicketResource;
use App\Filament\Widgets\BrandOverview;
use App\Filament\Widgets\EventActivityChart;
use App\Filament\Widgets\MemberActivityChart;
use App\Filament\Widgets\RecentStaffActivity;
use App\Filament\Widgets\VerifiedSalesChart;
use App\Modules\Brand\Brand;
use App\Modules\Profile\BiodataDownload;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('moderation')
            ->path('admin')
            ->brandName('Matrimony Staff')
            ->colors(['primary' => Color::hex('#2563eb')])
            ->renderHook(PanelsRenderHook::HEAD_START,
                fn () => new HtmlString('<meta name="robots" content="noindex, nofollow">'),
                scopes: [ViewProfile::class, PrintProfile::class])
            ->renderHook(PanelsRenderHook::STYLES_AFTER,
                fn () => new HtmlString('<link rel="stylesheet" href="'.e(asset('css/admin-profile.css')).'">'),
                scopes: [ViewProfile::class, PrintProfile::class])
            ->renderHook(PanelsRenderHook::STYLES_AFTER,
                fn () => new HtmlString('<link rel="stylesheet" href="'.e(asset('css/admin.css')).'?v=crm-3">'))
            ->renderHook(PanelsRenderHook::STYLES_AFTER,
                fn () => new HtmlString('<link rel="stylesheet" href="'.e(asset('css/admin-login.css')).'?v=2">'),
                scopes: [StaffLogin::class])
            ->globalSearchKeyBindings(['ctrl+k', 'meta+k'])
            ->globalSearchDebounce('300ms')
            ->sidebarWidth('16rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->navigationGroups(['Members & safety', 'Sales', 'Reports', 'Client services', 'Website', 'Administration'])
            ->navigationItems([
                NavigationItem::make('Visit site')->group('Website')->icon('heroicon-o-arrow-top-right-on-square')
                    ->sort(100)->url(fn () => $this->frontendUrl(), shouldOpenInNewTab: true)
                    ->visible(fn () => $this->frontendUrl() !== null),
                NavigationItem::make('Change password')->group('Administration')->icon('heroicon-o-key')
                    ->sort(1)->url(fn () => Filament::getProfileUrl())
                    ->visible(fn () => Filament::auth()->check() && Filament::getProfileUrl() !== null),
            ])
            ->login(StaffLogin::class)
            ->revealablePasswords()
            ->profile(EditStaffProfile::class)
            ->authGuard('staff')
            ->multiFactorAuthentication([AppAuthentication::make()->codeWindow(1)], isRequired: true)
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::get('/event-bookings/{reference}/quotation', [EventBookingResource::class, 'quotation'])
                    ->whereUlid('reference')->name('events.quotation')->middleware($panel->getMultiFactorAuthenticationRequiredMiddleware());
                Route::get('/review-photo/{photo}', [\App\Modules\Profile\Photos::class, 'staffPreview'])
                    ->whereUlid('photo')->name('review-photo')->middleware($panel->getMultiFactorAuthenticationRequiredMiddleware());
                Route::get('/profile-directory/{code}/biodata.pdf', [BiodataDownload::class, 'staff'])
                    ->where('code', 'TN-MAT-[0-9]{8}')->name('biodata.download')
                    ->middleware([$panel->getMultiFactorAuthenticationRequiredMiddleware(), 'throttle:6,1,staff-biodata:']);
                Route::get('/invoices/{invoice}/preview', [\App\Filament\Resources\InvoiceResource::class, 'preview'])
                    ->whereNumber('invoice')->name('invoice.preview')->middleware($panel->getMultiFactorAuthenticationRequiredMiddleware());
            })
            ->resources([
                ProfileDirectoryResource::class, \App\Filament\Resources\MemberDirectoryResource::class, ProfileResource::class, PhotoResource::class, ReportResource::class,
                OrderLedgerResource::class, \App\Filament\Resources\InvoiceResource::class, OfflineOrderResource::class, ManualPaymentRequestResource::class, TicketResource::class, LeadResource::class,
                EventBookingResource::class, HeroBannerResource::class, StaffActivityResource::class, StaffUserResource::class,
                \App\Filament\Resources\SalesReportResource::class,
                EmailSubscriptionResource::class,
                \App\Filament\Resources\MailChannelResource::class,
                \App\Filament\Resources\AstrologyRequestResource::class,
            ])
            ->pages([OperationsDashboard::class, MailSettingsPage::class, OtpSettingsPage::class,
                \App\Filament\Pages\PlanPackage::class, \App\Filament\Pages\BoosterPackage::class])
            ->widgets([BrandOverview::class, MemberActivityChart::class, VerifiedSalesChart::class, EventActivityChart::class, RecentStaffActivity::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true);
    }

    private function frontendUrl(): ?string
    {
        return once(function (): ?string {
            $staff = Filament::auth()->user();
            if (! $staff instanceof StaffUser) {
                return null;
            }

            $slug = Brand::query()->whereKey($staff->brand_id)->value('slug');
            $url = config("matrimony.web_origins.$slug");
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
                && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
                return $url;
            }

            return app()->environment('local') ? 'http://127.0.0.1:3000/' : null;
        });
    }
}
