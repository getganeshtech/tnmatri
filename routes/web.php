<?php

use App\Http\Controllers\Web\MemberActionController;
use App\Http\Controllers\Web\MemberPasswordController;
use App\Http\Controllers\Web\SiteController;
use App\Http\Controllers\Web\StaffMemberPreviewController;
use App\Http\Controllers\Web\SupportConversationController;
use App\Services\Web\CityMap;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/robots.txt', function () {
    $sitemap = rtrim(config('app.url'), '/').'/sitemap.xml';

    return response("User-agent: *\nDisallow: /admin\nDisallow: /api/\n\nSitemap: {$sitemap}\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
});
Route::get('/sitemap.xml', function () {
    return response()->view('web.sitemap', [
        'origin' => rtrim(config('app.url'), '/'),
        'paths' => [
            '/', '/plans', '/faq', '/safety', '/events', '/terms', '/privacy-policy',
            ...array_column(CityMap::entries([]), 'href'),
        ],
    ], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
});
Route::get('/sign-out', [SiteController::class, 'confirmLogout']);
Route::post('/staff-member-preview/stop', [StaffMemberPreviewController::class, 'stop'])
    ->name('staff-member-preview.stop');
Route::get('/support/guest', [SupportConversationController::class, 'guest'])->name('support.guest');
Route::post('/support/guest', [SupportConversationController::class, 'start'])
    ->middleware('throttle:4,1,guest-support-start:')->name('support.guest.start');
Route::post('/support/guest/{ticket}/reply', [SupportConversationController::class, 'reply'])->whereUlid('ticket')
    ->middleware('throttle:15,1,guest-support-reply:')->name('support.guest.reply');
Route::get('/support/guest/conversations', [SupportConversationController::class, 'guestTranscripts'])
    ->middleware('throttle:30,1,guest-support-poll:')->name('support.guest.transcripts');
Route::get('/support/conversations', [SupportConversationController::class, 'memberTranscripts'])
    ->middleware('throttle:30,1,member-support-poll:')->name('support.member.transcripts');
Route::get('/astrology', [MemberActionController::class, 'astrology'])->name('web.astrology');
Route::get('/forgot-password', [MemberPasswordController::class, 'forgot'])->name('member.forgot');
Route::post('/forgot-password', [MemberPasswordController::class, 'send'])->middleware('throttle:5,1,member-reset:');
Route::get('/reset-password/{member}', [MemberPasswordController::class, 'reset'])->whereNumber('member')->middleware('signed:relative')->name('member.reset');
Route::post('/reset-password/{member}', [MemberPasswordController::class, 'update'])->whereNumber('member')->middleware(['signed:relative', 'throttle:5,1,member-reset:']);
Route::post('/verify-member-email', [MemberPasswordController::class, 'resendVerification'])->middleware('throttle:5,1,member-verify:')->name('member.verify.resend');
Route::get('/verify-member-email/{member}', [MemberPasswordController::class, 'verify'])->whereNumber('member')->middleware('signed:relative')->name('member.verify');
Route::get('/verify-member-mobile', [MemberPasswordController::class, 'mobileVerification'])->name('member.mobile.verify');
Route::post('/verify-member-mobile/send', [MemberPasswordController::class, 'sendMobileVerification'])->middleware('throttle:5,1,member-mobile-send:')->name('member.mobile.send');
Route::post('/verify-member-mobile', [MemberPasswordController::class, 'confirmMobileVerification'])->middleware('throttle:15,1,member-mobile-confirm:')->name('member.mobile.confirm');
Route::get('/payment/upi/{kind}/{product}', [MemberActionController::class, 'payment'])
    ->whereIn('kind', ['membership', 'boost'])->where('product', '[a-z0-9-]+')->name('web.payment.upi');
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
Route::get('/profiles/{item}/print', [SiteController::class, 'printProfile'])
    ->where('item', '[0-9A-HJKMNP-TV-Z]{26}|TN-MAT-[0-9]{8}')
    ->middleware('throttle:12,1,profile-print:')->name('member.profile.print');
Route::get('/profile-preview/{item}', [SiteController::class, 'page'])
    ->where('item', 'TN-MAT-[0-9]{8}')->defaults('page', 'public-profile')->name('public.profile');
Route::get('/report/{item}', [SiteController::class, 'page'])
    ->where('item', '[0-9A-HJKMNP-TV-Z]{26}|TN-MAT-[0-9]{8}')
    ->defaults('page', 'report');
Route::get('/search-listings/{item}', [SiteController::class, 'page'])
    ->where('item', 'TN-MAT-[0-9]{8}')
    ->defaults('page', 'listing');
Route::get('/matrimony/{city}', [SiteController::class, 'page'])
    ->where('city', '[a-z-]+')
    ->defaults('page', 'city');

Route::get('/actions/interest-decision', fn () => redirect('/interests'));
Route::patch('/actions/interest-decision', [MemberActionController::class, 'handle'])
    ->defaults('action', 'interest-decision');

Route::post('/actions/{action}', [MemberActionController::class, 'handle'])
    ->where('action', '[a-z-]+')
    ->name('web.action');
