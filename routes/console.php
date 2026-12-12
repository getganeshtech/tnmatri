<?php

use App\Filament\StaffUser;
use App\Modules\Authentication\RegistrationCode;
use App\Modules\Brand\Brand;
use App\Modules\Profile\Visits;
use App\Modules\Search\SavedSearchAlerts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Schedule::call(fn () => RegistrationCode::query()->where('expires_at', '<', now()->subDay())->delete())
    ->name('prune-registration-codes')->daily();
Schedule::call(fn () => Artisan::call('sanctum:prune-expired', ['--hours' => 24]))->name('prune-expired-member-tokens')->daily();
Schedule::call(fn () => app(Visits::class)->prune())->name('prune-profile-visits')->daily();
Schedule::call(fn () => app()->call([app(SavedSearchAlerts::class), 'deliver']))->name('saved-search-alerts')->hourly()->withoutOverlapping();
Schedule::call(fn () => app(\App\Modules\Notification\SiteEmails::class)->scheduled())->name('scheduled-site-emails')->timezone('Asia/Kolkata')->hourly()->withoutOverlapping();
Schedule::call(fn () => app(\App\Modules\Notification\SiteEmails::class)->matchDigests())->name('profile-match-digests')->timezone('Asia/Kolkata')->dailyAt('10:00')->withoutOverlapping();

Artisan::command('matrimony:backfill-invoices', function (): void {
    \App\Modules\Payment\Order::where('status', 'paid')->with('user')
        ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('invoices')->whereColumn('invoices.order_id', 'orders.id'))
        ->chunkById(100, function ($orders): void {
            foreach ($orders as $order) {
                \App\Modules\Payment\Invoice::issue($order);
            }
        });
    $this->info('Verified orders reconciled. No emails were sent.');
});

Artisan::command('matrimony:provision-moderator {brand} {--role=moderator}', function (): int {
    $brand = Brand::query()->where('slug', $this->argument('brand'))->where('active', true)->firstOrFail();
    $data = [
        'name' => $this->ask('Staff name'),
        'email' => strtolower((string) $this->ask('Email address')),
        'password' => $this->secret('Password'),
        'role' => $this->option('role'),
    ];
    $validator = Validator::make($data, [
        'name' => 'required|string|max:100',
        'email' => 'required|email:rfc|max:190|unique:staff_users,email',
        'password' => ['required', 'string', 'min:14', 'regex:/\A[\x20-\x7E]{14,72}\z/'],
        'role' => 'required|in:moderator,finance,support,brand_admin,relationship_manager',
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    StaffUser::create($data + ['brand_id' => $brand->id]);
    $this->info('Staff account created. Sign in at /admin and enroll an authenticator.');

    return 0;
});
