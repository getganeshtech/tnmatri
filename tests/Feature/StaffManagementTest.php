<?php

namespace Tests\Feature;

use App\Filament\Pages\EditStaffProfile;
use App\Filament\Resources\StaffUserResource;
use App\Filament\Resources\StaffUserResource\Pages\ManageStaffUsers;
use App\Filament\StaffUser;
use App\Modules\Brand\Brand;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_login_keeps_branding_on_authenticator_challenge(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $staff = StaffUser::create(['brand_id' => $brand->id, 'name' => 'Sample Staff',
            'email' => 'challenge@example.test', 'password' => 'sample-passphrase']);
        $authenticator = new \PragmaRX\Google2FA\Google2FA;
        $secret = $authenticator->generateSecretKey();
        $staff->saveAppAuthenticationSecret($secret);

        $this->get('/admin/login')->assertOk()->assertSee('admin-login.css?v=2');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $login = Livewire::test(\App\Filament\Pages\StaffLogin::class)
            ->assertSee('staff-login-brand', false)
            ->set('data.email', $staff->email)->set('data.password', 'sample-passphrase')
            ->call('authenticate')->assertHasNoErrors()
            ->assertSee('Verify your identity')->assertSee('Confirm sign in')
            ->assertSee('staff-login-verification', false)->assertSee('staff-login-brand', false);
        $this->assertGuest('staff');

        $login->set('data.multiFactor.app.code', $authenticator->getCurrentOtp($secret))
            ->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($staff, 'staff');
    }

    public function test_brand_admin_can_add_brand_scoped_staff_without_exposing_passwords(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $this->signInStaff($brand, 'brand_admin');

        Livewire::test(ManageStaffUsers::class)
            ->callAction('create', data: [
                'name' => 'Support Operator',
                'email' => 'support-operator@example.test',
                'role' => 'support',
                'active' => true,
                'password' => 'Staff-create-passphrase-2026',
                'password_confirmation' => 'Staff-create-passphrase-2026',
            ])
            ->assertHasNoActionErrors();

        $staff = StaffUser::where('email', 'support-operator@example.test')->sole();
        $this->assertSame($brand->id, $staff->brand_id);
        $this->assertSame('support', $staff->role);
        $this->assertTrue(Hash::check('Staff-create-passphrase-2026', $staff->password));
        $this->assertNotSame('Staff-create-passphrase-2026', $staff->password);
    }

    public function test_staff_management_is_brand_scoped_and_protects_admin_and_self_accounts(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $otherBrand = Brand::where('slug', 'indianmatrimony')->sole();
        $admin = $this->signInStaff($brand, 'brand_admin');
        $sameBrandStaff = $this->makeStaff($brand, 'moderator', 'moderator@example.test');
        $sameBrandAdmin = $this->makeStaff($brand, 'brand_admin', 'other-admin@example.test');
        $otherBrandStaff = $this->makeStaff($otherBrand, 'moderator', 'other-brand@example.test');

        $this->assertTrue(StaffUserResource::canEdit($sameBrandStaff));
        $this->assertFalse(StaffUserResource::canEdit($admin));
        $this->assertFalse(StaffUserResource::canEdit($sameBrandAdmin));
        $this->assertFalse(StaffUserResource::canEdit($otherBrandStaff));
        $this->assertSame(
            [$admin->id, $sameBrandStaff->id, $sameBrandAdmin->id],
            StaffUserResource::getEloquentQuery()->orderBy('id')->pluck('id')->all(),
        );
    }

    public function test_non_admin_staff_cannot_manage_staff_accounts(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $this->signInStaff($brand, 'moderator');

        $this->assertFalse(StaffUserResource::canViewAny());
        $this->assertFalse(StaffUserResource::canCreate());
    }

    public function test_staff_cannot_create_another_brand_admin(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $this->signInStaff($brand, 'brand_admin');

        Livewire::test(ManageStaffUsers::class)
            ->callAction('create', data: [
                'name' => 'Escalated Operator',
                'email' => 'escalated@example.test',
                'role' => 'brand_admin',
                'active' => true,
                'password' => 'Staff-create-passphrase-2026',
                'password_confirmation' => 'Staff-create-passphrase-2026',
            ])
            ->assertHasActionErrors(['role']);

        $this->assertDatabaseMissing('staff_users', ['email' => 'escalated@example.test']);
    }

    public function test_brand_admin_can_disable_staff_without_deleting_their_account(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $this->signInStaff($brand, 'brand_admin');
        $staff = $this->makeStaff($brand, 'moderator', 'moderator@example.test', 'staff-password-2026');

        $panel = Livewire::test(ManageStaffUsers::class)
            ->assertCanSeeTableRecords([$staff])
            ->mountAction(TestAction::make('edit')->table($staff))
            ->assertSet('mountedActions.0.data.password', null)
            ->assertSet('mountedActions.0.data.active', true);

        $panel->set('mountedActions.0.data.name', 'Disabled Operator')
            ->set('mountedActions.0.data.active', false)
            ->assertSet('mountedActions.0.data.active', false)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('Disabled Operator', $staff->refresh()->name);
        $this->assertFalse($staff->active);
        $this->assertTrue(Hash::check('staff-password-2026', $staff->password));
    }

    public function test_staff_can_change_password_after_entering_the_current_password(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $staff = $this->signInStaff($brand, 'brand_admin', 'old-staff-password-2026');

        $form = [
            'name' => $staff->name,
            'email' => $staff->email,
            'password' => 'new-staff-password-2026',
            'passwordConfirmation' => 'new-staff-password-2026',
            'currentPassword' => 'old-staff-password-2026',
        ];

        Livewire::test(EditStaffProfile::class)
            ->fillForm([
                'name' => $staff->name,
                'email' => $staff->email,
                'password' => null,
                'passwordConfirmation' => null,
                'currentPassword' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditStaffProfile::class)
            ->fillForm([...$form, 'currentPassword' => 'incorrect-current-password'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertTrue(Hash::check('old-staff-password-2026', $staff->fresh()->password));

        Livewire::test(EditStaffProfile::class)
            ->fillForm($form)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('new-staff-password-2026', $staff->fresh()->password));

        Livewire::test(EditStaffProfile::class)
            ->fillForm([
                ...$form,
                'password' => 'too-short',
                'passwordConfirmation' => 'too-short',
            ])
            ->call('save')
            ->assertHasFormErrors(['password']);
    }

    private function signInStaff(Brand $brand, string $role, string $password = 'local-test-passphrase'): StaffUser
    {
        $staff = $this->makeStaff($brand, $role, "$role@example.test", $password);
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));

        return $staff;
    }

    private function makeStaff(Brand $brand, string $role, string $email, string $password = 'local-test-passphrase'): StaffUser
    {
        return StaffUser::create([
            'brand_id' => $brand->id,
            'name' => 'Test Staff',
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ]);
    }
}
