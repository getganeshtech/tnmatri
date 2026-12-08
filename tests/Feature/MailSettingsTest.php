<?php

namespace Tests\Feature;

use App\Modules\Brand\Brand;
use App\Modules\CMS\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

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
