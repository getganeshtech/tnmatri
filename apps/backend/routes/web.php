<?php

use App\Http\Controllers\Web\MemberActionController;
use App\Http\Controllers\Web\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/public-photos/{photo}', [SiteController::class, 'photo'])
    ->where('photo', '[0-9A-HJKMNP-TV-Z]{26}')
    ->name('public.photo');
Route::get('/member-photos/{photo}', [SiteController::class, 'memberPhoto'])
    ->where('photo', '[0-9A-HJKMNP-TV-Z]{26}')
    ->name('member.photo');

foreach ([
    '/login' => 'login',
    '/register' => 'register',
    '/register/verify' => 'verify',
    '/register/password' => 'password',
    '/dashboard' => 'dashboard',
    '/discover' => 'discover',
    '/matches' => 'matches',
    '/profile' => 'profile',
    '/profile/preferences' => 'preferences',
    '/profile/privacy' => 'privacy',
    '/profile/photos' => 'photos',
    '/profile/visitors' => 'visitors',
    '/interests' => 'interests',
    '/shortlist' => 'shortlist',
    '/messages' => 'messages',
    '/notifications' => 'notifications',
    '/billing' => 'billing',
    '/my-boosts' => 'boosts',
    '/boosts' => 'boost-packages',
    '/visitors' => 'visitors',
    '/support' => 'support',
    '/assisted' => 'assisted',
    '/plans' => 'plans',
    '/boost-packages' => 'boost-packages',
    '/search-listings' => 'search-listings',
    '/faq' => 'faq',
    '/safety' => 'safety',
    '/events' => 'events',
    '/events/quote' => 'quote',
    '/terms' => 'terms',
    '/privacy-policy' => 'privacy-policy',
] as $uri => $page) {
    Route::get($uri, [SiteController::class, 'page'])->defaults('page', $page);
}

Route::get('/messages/{item}', [SiteController::class, 'page'])
    ->where('item', '[0-9A-HJKMNP-TV-Z]{26}')
    ->defaults('page', 'messages');
Route::get('/profiles/{item}', [SiteController::class, 'page'])
    ->where('item', '[0-9A-HJKMNP-TV-Z]{26}|TN-MAT-[0-9]{8}')
    ->defaults('page', 'profile-detail');
Route::get('/report/{item}', [SiteController::class, 'page'])
    ->where('item', '[0-9A-HJKMNP-TV-Z]{26}|TN-MAT-[0-9]{8}')
    ->defaults('page', 'report');
Route::get('/search-listings/{item}', [SiteController::class, 'page'])
    ->where('item', 'TN-MAT-[0-9]{8}')
    ->defaults('page', 'listing');
Route::get('/matrimony/{city}', [SiteController::class, 'page'])
    ->where('city', '[a-z-]+')
    ->defaults('page', 'city');

Route::post('/actions/{action}', [MemberActionController::class, 'handle'])
    ->where('action', '[a-z-]+')
    ->name('web.action');
