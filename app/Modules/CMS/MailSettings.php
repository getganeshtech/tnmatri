<?php

namespace App\Modules\CMS;

use App\Modules\Brand\Brand;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailSettings
{
    public function current(Brand $brand): array
    {
        $saved = $brand->mail_settings ?? [];
        $settings = array_merge($this->defaults($brand), $saved === [] ? [] : $saved);
        $settings['password'] = '';

        return $settings;
    }

    public function save(Brand $brand, array $data): void
    {
        if (! filled($data['password'] ?? null)) {
            $data['password'] = ($brand->mail_settings ?? [])['password'] ?? '';
        }

        $brand->forceFill(['mail_settings' => $this->clean($data)])->save();
        $this->apply($brand);
    }

    public function apply(Brand $brand): void
    {
        $settings = $brand->mail_settings ?? [];
        if (! (bool) ($settings['enabled'] ?? false)) {
            return;
        }

        $config = config('mail');
        $config['default'] = 'smtp';
        $config['mailers']['smtp'] = [
            'transport' => 'smtp',
            'scheme' => $settings['scheme'] ?? 'smtp',
            'host' => $settings['host'] ?? 'smtp.hostinger.com',
            'port' => (int) ($settings['port'] ?? 587),
            'username' => $settings['username'] ?? null,
            'password' => $settings['password'] ?? null,
            'timeout' => 10,
        ];
        $config['from'] = [
            'address' => $settings['from_address'] ?? ($settings['username'] ?? config('mail.from.address')),
            'name' => $settings['from_name'] ?? config('mail.from.name'),
        ];
        config()->set('mail', $config);
    }

    public function sendTestMail(Brand $brand, ?string $recipient = null): string
    {
        $original = config('mail');
        $this->apply($brand);
        $mailer = config('mail.default');
        $from = config('mail.from');
        $to = filled($recipient) ? $recipient : $from['address'];
        try {
            if (in_array($mailer, ['log', 'array'], true)) {
                throw new \RuntimeException('Configure a delivery mailer before sending a test email.');
            }
            Mail::purge($mailer);
            Mail::raw(
                "This is a test of the {$brand->name} email configuration.",
                fn ($message) => $message
                    ->to($to)
                    ->from($from['address'], $from['name'])
                    ->subject('SMTP test — '.$brand->name)
            );
        } catch (Throwable $exception) {
            report($exception);
            throw new \RuntimeException('The test email could not be sent. Check your saved mail settings and try again.', previous: $exception);
        } finally {
            Mail::purge($mailer);
            config(['mail' => $original]);
        }

        return $to;
    }

    private function defaults(Brand $brand): array
    {
        return [
            'enabled' => false,
            'transport' => 'smtp',
            'host' => 'smtp.hostinger.com',
            'port' => 587,
            'scheme' => 'smtp',
            'username' => 'support@tnmatri.com',
            'password' => '',
            'from_address' => 'support@tnmatri.com',
            'from_name' => $brand->name,
        ];
    }

    private function clean(array $data): array
    {
        $scheme = $data['scheme'] ?? 'smtp';

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'transport' => 'smtp',
            'host' => trim((string) ($data['host'] ?? '')),
            'port' => (int) ($data['port'] ?? 587),
            'scheme' => in_array($scheme, ['smtp', 'smtps'], true) ? $scheme : 'smtp',
            'username' => trim((string) ($data['username'] ?? '')),
            'password' => (string) ($data['password'] ?? ''),
            'from_address' => trim((string) ($data['from_address'] ?? '')),
            'from_name' => trim((string) ($data['from_name'] ?? '')),
        ];
    }
}
