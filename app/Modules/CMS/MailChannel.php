<?php

namespace App\Modules\CMS;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class MailChannel extends Model
{
    public const CATEGORIES = ['account' => 'Signup, email verification & password reset', 'sales' => 'Payments, invoices & expiry', 'support' => 'Support tickets & replies', 'profile' => 'Profile review & matches', 'default' => 'Default'];

    protected $fillable = ['brand_id', 'name', 'transport', 'category', 'from_address', 'credentials', 'enabled'];

    protected $hidden = ['credentials'];

    protected $casts = ['credentials' => 'encrypted:array', 'enabled' => 'boolean'];

    public static function forCategory(int $brandId, string $category): ?self
    {
        $channels = self::query()->where('brand_id', $brandId)->where('enabled', true);
        foreach (array_unique([$category, 'default']) as $choice) {
            $channel = (clone $channels)->where(function ($query) use ($brandId, $choice): void {
                $query->where('category', $choice)->orWhereIn('id', DB::table('mail_channel_categories')
                    ->where('brand_id', $brandId)->where('category', $choice)->select('mail_channel_id'));
            })->first();
            if ($channel) {
                return $channel;
            }
        }

        return null;
    }

    public function deliver(string $to, string $subject, string $html, string $text, ?array $attachment = null): void
    {
        $secret = $this->credentials;
        if ($this->transport === 'resend') {
            $response = Http::withToken($secret['secret'])->acceptJson()->timeout(12)->withoutRedirecting()
                ->post('https://api.resend.com/emails', [
                    'from' => $this->from_address, 'to' => [$to], 'subject' => $subject, 'html' => $html, 'text' => $text,
                ] + ($attachment ? ['attachments' => [['filename' => $attachment['name'], 'content' => base64_encode($attachment['content'])]]] : []));
            if (! $response->successful() || ! $response->json('id')) {
                throw new \RuntimeException('Resend rejected the email (HTTP '.$response->status().'). Check the API key and verified sender.');
            }

            return;
        }

        $key = 'mail.mailers.channel';
        $original = config($key);
        config([$key => ['transport' => 'smtp', 'scheme' => (int) $secret['port'] === 465 ? 'smtps' : 'smtp', 'require_tls' => true,
            'host' => $secret['host'], 'port' => (int) $secret['port'], 'username' => $secret['username'], 'password' => $secret['secret'], 'timeout' => 12]]);
        Mail::purge('channel');
        try {
            Mail::mailer('channel')->html($html, function ($mail) use ($to, $subject, $text, $attachment): void {
                $mail->from($this->from_address)->to($to)->subject($subject);
                $mail->getSymfonyMessage()->text($text);
                if ($attachment) {
                    $mail->attachData($attachment['content'], $attachment['name'], ['mime' => 'application/pdf']);
                }
            });
        } finally {
            Mail::purge('channel');
            config([$key => $original]);
        }
    }
}
