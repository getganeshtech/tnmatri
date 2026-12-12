<?php

namespace App\Modules\Notification;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Payment\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class SiteEmails
{
    public function verifyAddress(User $member, bool $welcome = false): void
    {
        $link = URL::temporarySignedRoute('member.verify', now()->addDay(), [
            'member' => $member->id, 'address' => hash('sha256', $member->email),
        ], absolute: false);
        $this->member($member->id, $welcome ? 'Welcome to Tamizhan Matrimony' : 'Verify your email address',
            'Verify your email address using this link within 24 hours so you can recover your account. You can complete your profile from your member dashboard.',
            'Verify my email', $link);
    }

    public function member(int $id, string $subject, string $body, string $button, string $path, ?int $invoiceId = null): void
    {
        $member = User::find($id);
        if ($member) {
            $this->send($member->brand_id, $member->email, $subject, $body, $button, $path, $invoiceId);
        }
    }

    public function staff(int $brand, array $roles, string $subject, string $body, string $button, string $path): void
    {
        foreach (StaffUser::where('brand_id', $brand)->where('active', true)->whereIn('role', $roles)->distinct()->pluck('email') as $email) {
            $this->send($brand, $email, $subject, $body, $button, $path);
        }
    }

    private function send(int $brand, string $email, string $subject, string $body, string $button, string $path, ?int $invoiceId = null, ?int $matchesFor = null): void
    {
        $slug = Brand::find($brand)?->slug;
        if (! $slug) {
            return;
        }
        $origin = config('matrimony.web_origins.'.$slug) ?: config('app.url');
        $url = str_starts_with($path, '/') ? rtrim($origin, '/').$path : $path;
        SendSiteEmail::dispatch($brand, $email, $subject, $body, $button, $url, $invoiceId, $matchesFor);
    }

    public function approved(Order $order): void
    {
        $boost = $order->kind === 'boost';
        $period = DB::table($boost ? 'boost_orders' : 'subscriptions')->where('order_id', $order->id)->first();
        $status = $order->kind === 'astrology' ? 'awaiting preparation' : (! $period?->starts_at ? 'ready to schedule' : (CarbonImmutable::parse($period->starts_at)->isFuture() ? 'scheduled' : 'active'));
        $dates = $period?->starts_at && $period?->ends_at
            ? ' Starts '.$this->date($period->starts_at).' and ends '.$this->date($period->ends_at).'.' : '';
        $body = "Payment was verified for {$order->product_name}, order {$order->public_id}. The package is {$status}.".$dates;
        $invoice = \App\Modules\Payment\Invoice::where('order_id', $order->id)->firstOrFail();
        $this->member($order->user_id, "Your {$order->product_name} is {$status}", $body.' Your paid invoice is attached.', 'View my purchase', match ($order->kind) {
            'boost' => '/my-boosts', 'astrology' => '/astrology', default => '/billing',
        }, $invoice->id);
        $this->staff($order->brand_id, ['brand_admin', 'finance'], 'Package approved · '.$order->public_id, $body, 'View order', '/admin/order-ledger?tableSearch='.$order->public_id);
    }

    public function scheduled(): void
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $yesterday = $today->subDay();
        foreach (Brand::where('active', true)->get() as $brand) {
            $signups = User::where('brand_id', $brand->id)->where('created_at', '>=', $yesterday->utc())->where('created_at', '<', $today->utc())->count();
            $submitted = DB::table('profiles')->where('brand_id', $brand->id)->where('submitted_at', '>=', $yesterday->utc())->where('submitted_at', '<', $today->utc())->count();
            if (($signups || $submitted) && Cache::add('mail:signup-summary:'.$brand->id.':'.$yesterday->toDateString(), true, now()->addDays(7))) {
                $this->staff($brand->id, ['brand_admin'], 'Signup summary · '.$yesterday->format('d M Y'), "$signups member accounts were created and $submitted profiles were submitted for review.", 'Open admin dashboard', '/admin');
            }
        }

        $this->packageExpiry($today, 'subscriptions', 'membership', '/billing');
        $this->packageExpiry($today, 'boost_orders', 'profile boost', '/my-boosts');
    }

    public function matchDigests(): void
    {
        $until = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->addDays(2);
        User::query()->whereNotNull('email_verified_at')
            ->whereHas('profile', fn ($query) => $query->where('status', 'approved'))
            ->whereIn('brand_id', Brand::query()->where('active', true)->select('id'))
            ->select(['id', 'brand_id', 'email'])->chunkById(100, function ($members) use ($until): void {
                foreach ($members as $member) {
                    $key = 'mail:match-digest:'.$member->id;
                    if (Cache::add($key, true, $until)) {
                        try {
                            $this->send($member->brand_id, $member->email, 'Your profile matches',
                                'Here are profiles that match your preferences.', 'See all matches', '/matches', matchesFor: $member->id);
                        } catch (\Throwable $exception) {
                            Cache::forget($key);
                            report($exception);
                        }
                    }
                }
            });
    }

    private function packageExpiry(CarbonImmutable $today, string $table, string $kind, string $path): void
    {
        foreach ([7, 1, -1, 0] as $days) {
            $date = $today->addDays($days);
            $from = $date->utc();
            $until = ($days === 0 ? CarbonImmutable::now() : $date->addDay())->utc();
            DB::table($table.' as term')->join('orders as o', 'o.id', '=', 'term.order_id')
                ->join('brands as b', 'b.id', '=', 'o.brand_id')->where('b.active', true)
                ->where('o.status', 'paid')->where('term.ends_at', '>=', $from)->where('term.ends_at', '<', $until)
                ->when($table === 'subscriptions', fn ($query) => $query->whereNotExists(
                    fn ($newer) => $newer->selectRaw('1')->from('subscriptions as newer')
                        ->whereColumn('newer.user_id', 'term.user_id')->whereColumn('newer.id', '>', 'term.id')
                ))
                ->select('term.id', 'term.user_id', 'term.ends_at', 'o.brand_id', 'o.public_id', 'o.product_name')
                ->chunkById(100, function ($rows) use ($days, $table, $kind, $path): void {
                    foreach ($rows as $row) {
                        $ended = $days <= 0;
                        $prefix = $table === 'subscriptions' ? 'mail:expiry:' : 'mail:boost-expiry:';
                        $key = $prefix.$row->id.':'.$row->ends_at.':'.($ended ? 'ended' : $days);
                        $rememberUntil = now()->addDays(30);
                        $when = $this->date($row->ends_at);
                        $label = "{$row->product_name} {$kind}";
                        $state = $ended ? 'has ended' : 'ends soon';
                        $timing = ($ended ? 'ended' : 'ends')." on {$when}.";
                        if (Cache::add($key, true, $rememberUntil)) {
                            $this->member($row->user_id, "Your {$label} {$state}", "Your {$label} {$timing}", 'View package', $path);
                        }
                        if (Cache::add($key.':staff', true, $rememberUntil)) {
                            $this->staff($row->brand_id, ['brand_admin'], "{$label} {$state}",
                                "The {$label} for order {$row->public_id} {$timing}", 'View order', '/admin/order-ledger?tableSearch='.$row->public_id);
                        }
                    }
                }, 'term.id', 'id');
        }
    }

    private function date(string $value): string
    {
        return CarbonImmutable::parse($value)->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST';
    }
}
