<?php

namespace Tests\Feature;

use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\OrderLedgerResource;
use App\Filament\Resources\ProfileDirectoryResource;
use App\Filament\Resources\StaffActivityResource;
use App\Filament\StaffUser;
use App\Filament\Widgets\EventActivityChart;
use App\Filament\Widgets\MemberActivityChart;
use App\Filament\Widgets\VerifiedSalesChart;
use App\Models\User;
use App\Modules\Brand\Brand;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OperationsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_and_charts_include_only_the_current_brand_in_ist(): void
    {
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 00:10:00', 'Asia/Kolkata')->utc());
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $other = Brand::where('slug', 'indianmatrimony')->sole();
        foreach ([$brand, $other] as $owner) {
            $member = User::create(['brand_id' => $owner->id, 'email' => "$owner->slug@example.test", 'password' => 'member-test-password']);
            $member->profile()->create(['brand_id' => $owner->id, 'public_id' => (string) Str::ulid(), 'submitted_at' => now(), 'answers' => []]);
        }
        $this->signInStaff($brand, 'brand_admin');

        Livewire::test(OperationsDashboard::class)
            ->assertSeeInOrder(['Operations dashboard', 'Overview', 'Verified gross sales', 'Upcoming bookings', 'Activity Trends', 'Chart period (IST)'])
            ->set('filters.period', '7')->assertSet('filters.period', '7')->assertHasNoErrors();
        $widget = new class extends MemberActivityChart
        {
            public function chartData(): array
            {
                return $this->getData();
            }
        };
        $widget->pageFilters = ['period' => '7'];
        $chart = $widget->chartData();
        $this->assertCount(7, $chart['labels']);
        $this->assertSame('04 Dec', $chart['labels'][6]);
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], $chart['datasets'][0]['data']);
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], $chart['datasets'][1]['data']);
        $this->assertSame(1, ProfileDirectoryResource::getEloquentQuery()->count());
        $this->assertCount(1, ProfileDirectoryResource::getGlobalSearchResults('01'));
    }

    public function test_support_dashboard_excludes_finance_and_staff_activity(): void
    {
        $this->seed();
        $this->signInStaff(Brand::where('slug', 'tamizhan')->sole(), 'support');

        Livewire::test(OperationsDashboard::class)->assertSee('Open support tickets')->assertDontSee('Verified gross sales');
        $this->assertTrue(EventActivityChart::canView());
        $this->assertFalse(VerifiedSalesChart::canView());
        $this->assertFalse(OrderLedgerResource::canAccess());
        $this->assertFalse(StaffActivityResource::canAccess());
        $this->assertFalse(ProfileDirectoryResource::canAccess());
    }

    private function signInStaff(Brand $brand, string $role): void
    {
        $this->actingAs(StaffUser::create([
            'brand_id' => $brand->id, 'name' => 'Operator', 'email' => "$role@example.test",
            'password' => 'local-test-passphrase', 'role' => $role,
        ]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
    }
}
