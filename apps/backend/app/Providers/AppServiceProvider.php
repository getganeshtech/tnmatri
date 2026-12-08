<?php

namespace App\Providers;

use App\Modules\Brand\Brand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('member-auth', function (Request $request) {
            $brand = $request->attributes->get(Brand::class)->id;
            $identity = $request->input('email') ?? $request->input('challenge_id');
            $subject = is_string($identity) ? strtolower(substr($identity, 0, 190)) : $request->ip();
            $action = $request->route()->getName();

            return [
                Limit::perMinute(30)->by('auth-ip:'.$action.':'.$request->ip()),
                Limit::perMinute(5)->by('auth-account:'.$action.':'.$brand.':'.hash('sha256', $subject)),
            ];
        });
    }
}
