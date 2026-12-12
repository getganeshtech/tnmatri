<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CMS\MailSettings;
use App\Modules\Notification\SendSiteEmail;
use App\Modules\Notification\SiteEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_assign_multiple_templates_to_one_email_channel(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $staff = \App\Filament\StaffUser::create([
            'brand_id' => $brand->id, 'role' => 'brand_admin', 'email' => 'multi-mail-admin@example.test',
            'name' => 'Mail admin', 'password' => 'synthetic-passphrase',
        ]);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');

        $data = [
            'name' => 'Shared channel', 'transport' => 'resend', 'categories' => ['sales', 'support'],
            'from_address' => 'mail@example.test', 'secret' => 'synthetic-token', 'enabled' => true,
        ];
        \Livewire\Livewire::test(\App\Filament\Resources\MailChannelResource\Pages\ListMailChannels::class)
            ->callAction(\Filament\Actions\Testing\TestAction::make('add')->table(), data: $data)->assertHasNoActionErrors();
        $channel = \App\Modules\CMS\MailChannel::sole();
        $this->assertTrue($channel->is(\App\Modules\CMS\MailChannel::forCategory($brand->id, 'sales')));
        $this->assertTrue($channel->is(\App\Modules\CMS\MailChannel::forCategory($brand->id, 'support')));

        \Livewire\Livewire::test(\App\Filament\Resources\MailChannelResource\Pages\ListMailChannels::class)
            ->callAction(\Filament\Actions\Testing\TestAction::make('edit')->table($channel), data: ['categories' => ['support']])
            ->assertHasNoActionErrors();
        $this->assertNull(\App\Modules\CMS\MailChannel::forCategory($brand->id, 'sales'));
        $this->assertTrue($channel->is(\App\Modules\CMS\MailChannel::forCategory($brand->id, 'support')));
    }

    public function test_sales_email_uses_its_brand_resend_channel(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $channel = \App\Modules\CMS\MailChannel::create([
            'brand_id' => $brand->id, 'name' => 'Sales', 'transport' => 'resend', 'category' => 'sales',
            'from_address' => 'sales@example.test', 'credentials' => ['secret' => 'synthetic-token'], 'enabled' => true,
        ]);
        $this->assertStringNotContainsString('synthetic-token', $channel->getRawOriginal('credentials'));
        \Illuminate\Support\Facades\Http::fake(['api.resend.com/*' => \Illuminate\Support\Facades\Http::response(['id' => 'test-id'])]);
        (new \App\Modules\Notification\SendSiteEmail($brand->id, 'member@example.test', 'Payment details received', 'Pending review', 'Open billing', 'https://example.test/billing'))->handle(app(MailSettings::class));
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request['from'] === 'sales@example.test' && $request['to'] === ['member@example.test']);
    }

    public function test_match_digest_sends_visible_profile_details_at_most_every_two_days(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $viewer = User::create(['brand_id' => $brand->id, 'email' => 'digest-viewer@example.test',
            'password' => 'synthetic-passphrase', 'email_verified_at' => now()]);
        $viewer->profile()->create(['brand_id' => $brand->id, 'public_id' => Str::ulid()->toString(), 'status' => 'approved',
            'gender' => 'woman', 'answers' => [7 => ['preferred_city' => ['Chennai']]]]);
        $candidate = User::create(['brand_id' => $brand->id, 'email' => 'digest-candidate@example.test', 'password' => 'synthetic-passphrase']);
        $profile = $candidate->profile()->create(['brand_id' => $brand->id, 'public_id' => Str::ulid()->toString(), 'status' => 'approved',
            'gender' => 'man', 'discoverable' => true, 'display_name' => 'Sample Match', 'city' => 'Chennai',
            'education' => 'B.Sc.', 'marriage_status' => 'Never married', 'date_of_birth' => '1995-01-01', 'answers' => []]);
        \App\Modules\CMS\MailChannel::create([
            'brand_id' => $brand->id, 'name' => 'Match mail', 'transport' => 'resend', 'category' => 'profile',
            'from_address' => 'matches@example.test', 'credentials' => ['secret' => 'synthetic-token'], 'enabled' => true,
        ]);
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'test-digest'])]);

        Queue::fake();
        app(SiteEmails::class)->matchDigests();
        app(SiteEmails::class)->matchDigests();
        Queue::assertPushed(SendSiteEmail::class, 1);
        $job = Queue::pushed(SendSiteEmail::class)->sole();
        $job->handle(app(MailSettings::class));
        [$message] = Http::recorded()->sole();
        foreach ([$profile->profile_code, 'Age', 'B.Sc.', 'Chennai', 'Never married', '/profiles/'.$profile->public_id] as $text) {
            $this->assertStringContainsString($text, $message['html']);
            $this->assertStringContainsString($text, $message['text']);
        }
        $this->assertStringNotContainsString($candidate->email, $message['html']);

        $this->travel(1)->day();
        app(SiteEmails::class)->matchDigests();
        Queue::assertPushed(SendSiteEmail::class, 1);
        $this->travel(1)->day();
        app(SiteEmails::class)->matchDigests();
        Queue::assertPushed(SendSiteEmail::class, 2);
        $profile->update(['discoverable' => false]);
        $job->handle(app(MailSettings::class));
        Http::assertSentCount(1);
    }

    public function test_admin_can_enter_a_test_recipient_without_saving_smtp_settings(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $staff = \App\Filament\StaffUser::create([
            'brand_id' => $brand->id, 'role' => 'brand_admin', 'email' => 'mail-admin@example.test',
            'name' => 'Mail admin', 'password' => 'synthetic-passphrase',
        ]);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');
        $this->mock(MailSettings::class, function ($mock): void {
            $mock->shouldReceive('current')->once()->andReturn([]);
            $mock->shouldReceive('sendTestMail')->once()->withArgs(fn ($brand, $recipient) => $recipient === 'recipient@example.test')
                ->andReturn('recipient@example.test');
        });
        \Livewire\Livewire::test(\App\Filament\Pages\MailSettingsPage::class)->assertSee('Test recipient email')
            ->set('testRecipient', 'recipient@example.test')->call('test')->assertHasNoErrors();
        $this->assertEmpty($brand->fresh()->mail_settings);
    }

    public function test_saved_smtp_password_is_never_returned_and_blank_updates_preserve_it(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $brand->forceFill(['mail_settings' => [
            'enabled' => false,
            'host' => 'smtp.hostinger.com',
            'port' => 465,
            'scheme' => 'smtps',
            'username' => 'mail@tnmatri.com',
            'password' => 'stored-test-password',
            'from_address' => 'mail@tnmatri.com',
            'from_name' => 'Tamizhan Matrimony',
        ]])->save();

        $mail = app(MailSettings::class);
        $current = $mail->current($brand);

        $this->assertSame('', $current['password']);

        $mail->save($brand, $current);

        $this->assertSame('stored-test-password', $brand->fresh()->mail_settings['password']);

        $mail->save($brand, array_merge($current, ['password' => 'rotated-test-password']));

        $this->assertSame('rotated-test-password', $brand->fresh()->mail_settings['password']);
    }
}
