<?php

namespace App\Modules\Notification;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CMS\MailSettings;
use App\Modules\Matchmaking\Matches;
use App\Modules\Matchmaking\PreferenceScore;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendSiteEmail implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];
    public ?int $matchesFor = null;

    public function __construct(
        public int $brandId,
        public string $recipient,
        public string $subject,
        public string $body,
        public string $button,
        public string $url,
        public ?int $invoiceId = null,
        ?int $matchesFor = null,
    ) {
        $this->matchesFor = $matchesFor;
        $this->onQueue('site-email')->afterCommit();
    }

    public function handle(MailSettings $settings): void
    {
        $brand = Brand::query()->where('active', true)->find($this->brandId);
        if (! $brand) {
            return;
        }

        $matches = null;
        if ($this->matchesFor !== null) {
            $member = User::with('profile')->where('brand_id', $brand->id)->where('email', $this->recipient)
                ->whereNotNull('email_verified_at')->find($this->matchesFor);
            if ($member?->profile?->status !== 'approved') {
                return;
            }
            $matches = app(Matches::class)->recommendations($member, app(ProfileDiscovery::class), app(PreferenceScore::class))
                ->take(4)->pluck('profile');
            if ($matches->isEmpty()) {
                return;
            }
        }
        $views = $matches === null
            ? ['html' => 'emails.site', 'text' => 'emails.site-text']
            : ['html' => 'emails.matches', 'text' => 'emails.matches-text'];
        $original = config('mail');
        try {
            $settings->apply($brand);
            Mail::purge(config('mail.default'));
            $invoice = $this->invoiceId ? \App\Modules\Payment\Invoice::where('brand_id', $brand->id)
                ->where('customer_email', $this->recipient)->findOrFail($this->invoiceId) : null;
            $content = [
                'brand' => $brand->name, 'heading' => $this->subject, 'body' => $this->body,
                'button' => $this->button, 'url' => $this->url,
            ];
            if ($matches !== null) {
                $content['matches'] = $matches;
                $content['profileUrl'] = \Illuminate\Support\Str::beforeLast($this->url, '/matches').'/profiles/';
            }
            $channel = \App\Modules\CMS\MailChannel::forCategory($brand->id, $this->category());
            if ($channel) {
                $channel->deliver($this->recipient, $this->subject, view($views['html'], $content)->render(), view($views['text'], $content)->render(),
                    $invoice ? ['name' => $invoice->number().'.pdf', 'content' => $invoice->pdf()] : null);

                return;
            }
            if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
                throw new \RuntimeException('A delivery mailer is required in production.');
            }
            Mail::send($views, $content, function ($mail) use ($invoice): void {
                $mail->to($this->recipient)->subject($this->subject);
                if ($invoice) {
                    $mail->attachData($invoice->pdf(), $invoice->number().'.pdf', ['mime' => 'application/pdf']);
                }
            });
        } finally {
            Mail::purge(config('mail.default'));
            config(['mail' => $original]);
        }
    }

    private function category(): string
    {
        $path = parse_url($this->url, PHP_URL_PATH) ?? '';

        return match (true) {
            str_contains(strtolower($this->subject), 'password'), str_contains(strtolower($this->subject), 'signup'),
            str_starts_with($this->subject, 'Welcome'), str_starts_with($path, '/verify-member-email') => 'account',
            $this->invoiceId !== null, preg_match('~^/(billing|my-boosts|astrology|admin/(order-ledger|offline-orders|astrology-requests))~', $path) === 1,
            str_starts_with($this->subject, 'Action required for order') => 'sales',
            in_array($path, ['/support', '/admin/tickets'], true) => 'support',
            in_array($path, ['/profile', '/matches', '/admin/profiles'], true) => 'profile',
            default => 'default',
        };
    }
}
