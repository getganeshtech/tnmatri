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
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::call(fn () => app(Visits::class)->prune())->name('prune-profile-visits')->daily();
Schedule::call(fn () => app()->call([app(SavedSearchAlerts::class), 'deliver']))->name('saved-search-alerts')->hourly()->withoutOverlapping();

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
