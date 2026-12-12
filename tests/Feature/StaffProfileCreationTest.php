<?php

namespace Tests\Feature;

use App\Filament\Resources\ProfileDirectoryResource\Pages\CreateProfile;
use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Profile\Photo;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StaffProfileCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_admin_can_create_a_profile_with_a_photo_and_activate_a_paid_plan(): void
    {
        $this->seed();
        Storage::fake('local');
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $staff = StaffUser::create(['brand_id' => $brand->id, 'role' => 'brand_admin', 'name' => 'Admin',
            'email' => 'create-profile@example.test', 'password' => 'sample-staff-password']);
        $password = 'sample-member-password';
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');

        $form = [
            'email' => 'new-member@example.test', 'mobile' => '+919000000001', 'password' => $password,
            'display_name' => 'Sample Member', 'gender' => 'woman', 'date_of_birth' => '1995-06-10', 'city' => 'Chennai',
            'consent' => true, 'activate' => true, 'package' => 'membership:silver',
            'payment_mode' => 'cash', 'reference' => 'Sample receipt', 'transaction_number' => 'SAMPLE-001',
            'transaction_date' => now('Asia/Kolkata')->toDateString(),
        ];
        Livewire::test(CreateProfile::class)->fillForm($form)->set('data.photos', [UploadedFile::fake()->image('sample.jpg', 400, 600)])
            ->call('create')->assertHasNoFormErrors();

        $member = User::where('email', 'new-member@example.test')->sole();
        $this->assertSame('approved', $member->profile->status);
        $this->assertNull($member->email_verified_at);
        $this->assertNull($member->mobile_verified_at);
        $this->assertDatabaseHas('orders', ['user_id' => $member->id, 'product_slug' => 'silver', 'status' => 'paid']);
        Storage::disk('local')->assertExists(Photo::where('user_id', $member->id)->where('status', 'pending')->sole()->path);
        $this->postJson('/api/v1/auth/login', ['email' => $member->email, 'password' => $password], ['X-Matrimony-Brand' => 'tamizhan'])->assertOk();

        Livewire::test(CreateProfile::class)->fillForm(array_replace($form, ['email' => 'duplicate-payment@example.test']))
            ->call('create')->assertHasFormErrors(['transaction_number']);
        $this->assertDatabaseMissing('users', ['email' => 'duplicate-payment@example.test']);

        $staff->update(['role' => 'moderator']);
        Livewire::test(CreateProfile::class)->assertForbidden();
    }
}
