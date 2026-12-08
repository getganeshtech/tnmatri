<?php

namespace Tests\Feature;

use App\Filament\Resources\HeroBannerResource;
use App\Filament\Resources\HeroBannerResource\Pages\ManageHeroBanners;
use App\Filament\StaffUser;
use App\Modules\Brand\Brand;
use App\Modules\CMS\HeroBanner;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class HeroBannersTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_admin_can_edit_and_upload_a_published_banner_for_their_brand(): void
    {
        $this->seed();
        Storage::fake('local');
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $otherBrand = Brand::where('slug', 'indianmatrimony')->sole();
        $banner = HeroBanner::where('brand_id', $brand->id)->where('preset', 'couple')->sole();
        $otherBanner = HeroBanner::where('brand_id', $otherBrand->id)->firstOrFail();
        $staff = StaffUser::create([
            'brand_id' => $brand->id, 'name' => 'Test editor', 'email' => 'admin@example.test',
            'password' => 'synthetic-passphrase', 'role' => 'brand_admin',
        ]);
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));

        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aIBsAAAAASUVORK5CYII=');
        $upload = UploadedFile::fake()->createWithContent('hero.png', $bytes);
        Livewire::test(ManageHeroBanners::class)->assertCanSeeTableRecords([$banner])->assertCanNotSeeTableRecords([$otherBanner])
            ->mountAction(TestAction::make('edit')->table($banner))
            ->set('mountedActions.0.data.image_path', [$upload])
            ->set('mountedActions.0.data.title', 'A new homepage heading')
            ->set('mountedActions.0.data.position', 1)
            ->callMountedAction()->assertHasNoActionErrors();

        $banner->refresh();
        $this->assertNotNull($banner->image_path);
        Storage::disk('local')->assertExists($banner->image_path);
        $headers = ['X-Matrimony-Brand' => $brand->slug];
        $this->getJson('/api/v1/hero-banners', $headers)->assertOk()
            ->assertJsonPath('data.0.title', 'A new homepage heading')->assertJsonPath('data.0.has_image', true)
            ->assertJsonMissingPath('data.0.image_path');
        $url = '/api/v1/hero-banners/'.$banner->public_id.'/image';
        $image = $this->get($url, $headers)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($bytes, $image->streamedContent());
        $this->get($url, ['X-Matrimony-Brand' => $otherBrand->slug])->assertNotFound();

        $banner->update(['active' => false]);
        $this->getJson('/api/v1/hero-banners', $headers)->assertJsonMissing(['id' => $banner->public_id]);
        $this->get($url, $headers)->assertNotFound();

        Livewire::test(ManageHeroBanners::class)->mountAction('create')
            ->set('mountedActions.0.data.title', 'Another banner')
            ->set('mountedActions.0.data.image_path', [UploadedFile::fake()->createWithContent('another.png', $bytes)])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertDatabaseHas('hero_banners', ['title' => 'Another banner', 'brand_id' => $brand->id, 'active' => true]);

        $staff->update(['role' => 'moderator']);
        $this->assertFalse(HeroBannerResource::canViewAny());
    }
}
