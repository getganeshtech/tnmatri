<?php

namespace App\Http\Controllers\Web;

use App\Services\Web\InternalApi;
use App\Modules\Payment\OrderCatalog;
use App\Modules\Payment\Orders;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MemberActionController
{
    public function astrology(InternalApi $api)
    {
        if (! session('matrimony.member_token')) {
            return redirect('/login?next=%2Fastrology');
        }
        $orders = $api->get('orders');
        if ($orders['status'] === 401) {
            return redirect('/login?next=%2Fastrology');
        }
        abort_unless($orders['ok'], 503);
        $brand = \App\Modules\Brand\Brand::where('slug', config('matrimony.brand'))->where('active', true)->firstOrFail();
        $package = $brand->astrology_fee_minor >= 100 && $orders['data']['can_order'] && $orders['data']['phonepe_qr_enabled']
            ? \App\Modules\Matchmaking\AstrologyRequest::package($brand) : null;

        return response()->view('web.upi-payment', ['package' => $package, 'modes' => Orders::UPI_APPS,
            'astrologyHistory' => $orders['data']['astrology_requests']])->header('Cache-Control', 'no-store');
    }

    public function payment(string $kind, string $product, InternalApi $api, OrderCatalog $catalog)
    {
        if (! session('matrimony.member_token')) {
            return redirect('/login?next='.urlencode(request()->getRequestUri()));
        }

        $orders = $api->get('orders');
        abort_unless(data_get($orders, 'data.can_order') && data_get($orders, 'data.phonepe_qr_enabled'), 403);

        return response()->view('web.upi-payment', [
            'package' => $catalog->snapshot($kind, $product, \App\Modules\Brand\Brand::where('slug', config('matrimony.brand'))->firstOrFail()->id),
            'modes' => Orders::UPI_APPS,
        ])->header('Cache-Control', 'no-store');
    }

    public function handle(string $action, Request $request, InternalApi $api)
    {
        if ($action === 'ticket-reply') {
            $data = $request->validate(['ticket' => ['required', 'ulid'], 'body' => ['required', 'string', 'max:3000']]);

            return $this->call($request, $api, 'POST', 'support/tickets/'.$data['ticket'].'/replies', ['body' => $data['body']]);
        }
        if ($action === 'photo-primary') {
            $request->validate(['photo_id' => ['required', 'ulid']]);
        }
        if ($action === 'boost-schedule') {
            $request->validate(['boost_id' => ['required', 'ulid']]);
        }
        $data = $request->except(['_token']);
        $paths = [
            'profile-step' => ['PATCH', 'profile/me'],
            'preferences' => ['PATCH', 'profile/me/preferences'],
            'visibility' => ['PATCH', 'profile/me/visibility'],
            'search-listing' => ['PATCH', 'profile/me/search-listing'],
            'public-details' => ['PATCH', 'profile/me/public-details'],
            'biodata' => ['PATCH', 'profile/me/biodata'],
            'porutham' => ['PATCH', 'profile/me/porutham'],
            'contact-sharing' => ['PATCH', 'profile/me/contact-sharing'],
            'visitor-settings' => ['PATCH', 'profile/me/visitors'],
            'interest' => ['POST', 'interests'],
            'shortlist-add' => ['POST', 'shortlists'],
            'shortlist-remove' => ['DELETE', 'shortlists/'.$request->input('profile_id')],
            'interest-decision' => ['PATCH', 'interests/'.$request->input('interest_id')],
            'block' => ['POST', 'profiles/'.$request->input('profile_id').'/block'],
            'unblock' => ['DELETE', 'profile/me/blocks/'.$request->input('profile_id')],
            'report' => ['POST', 'profiles/'.$request->input('profile_id').'/report'],
            'ticket' => ['POST', 'support/tickets'],
            'assisted-request' => ['POST', 'assisted'],
            'assisted-withdraw' => ['DELETE', 'assisted'],
            'notification-read-all' => ['POST', 'notifications/read-all'],
            'saved-search' => ['POST', 'saved-searches'],
            'saved-search-alerts' => ['PATCH', 'saved-searches/'.$request->input('search_id').'/alerts'],
            'saved-search-remove' => ['DELETE', 'saved-searches/'.$request->input('search_id')],
            'photo-remove' => ['DELETE', 'photos/'.$request->input('photo_id')],
            'photo-primary' => ['POST', 'photos/'.$request->input('photo_id').'/primary'],
            'boost-schedule' => ['POST', 'boosts/'.$request->input('boost_id').'/schedule'],
            'offline-order' => ['POST', 'orders/offline'],
            'manual-membership' => ['POST', 'orders/manual-membership'],
            'manual-boost' => ['POST', 'orders/manual-boost'],
        ];

        if ($action === 'login') {
            return $this->login($request, $api);
        }
        if ($action === 'register') {
            return $this->register($request, $api);
        }
        if ($action === 'verify-registration') {
            return $this->verifyRegistration($request, $api);
        }
        if ($action === 'logout') {
            return $this->logout($request, $api);
        }
        if ($action === 'email-subscription') {
            return $this->call($request, $api, 'POST', 'email-subscriptions');
        }
        if ($action === 'event-quote') {
            if ($request->input('city') === '__other') {
                $data['city'] = $request->validate(['other_city' => ['required', 'string', 'max:80']])['other_city'];
            }
            unset($data['other_city']);
            $data['client_id'] = Str::uuid()->toString();

            return $this->call($request, $api, 'POST', 'event-quotes', $data);
        }
        if ($action === 'offline-order') {
            $data['client_id'] = Str::uuid()->toString();
        }
        if ($action === 'cashfree-checkout' || $action === 'cashfree-confirm') {
            return $this->cashfree($action, $request, $api);
        }
        if ($action === 'photo-upload') {
            if (! session('matrimony.member_token')) {
                return $request->expectsJson() ? response()->json(['message' => 'Sign in again.'], 401) : redirect('/login');
            }
            $file = $request->file('image');
            if ($request->expectsJson()) {
                return $api->response('POST', 'photos', $request->only('visibility'), $file ? ['image' => $file] : []);
            }
            if ($file) {
                return $this->call($request, $api, 'POST', 'photos', $request->only('visibility'), ['image' => $file]);
            }

            $files = $request->validate([
                'images' => ['required', 'array', 'min:1', 'max:'.\App\Modules\Profile\Photos::MAX_PHOTOS],
                'images.*' => ['required', 'file'],
            ])['images'];
            $uploaded = 0;
            $errors = [];
            foreach ($files as $photo) {
                $result = $api->request('POST', 'photos', $request->only('visibility'), ['image' => $photo]);
                if ($result['ok']) {
                    $uploaded++;
                } else {
                    $errors[] = $photo->getClientOriginalName().' · '.$this->message($result);
                }
            }

            $summary = $uploaded.' of '.count($files).' uploaded.';

            return back()->with($errors ? 'error' : 'success', trim($summary.' '.implode(' ', $errors)));
        }
        if ($action === 'upi-receipt') {
            abort_unless(session('matrimony.member_token'), 401, 'Sign in again.');
            $receipt = $request->file('receipt');
            $result = $api->response('POST', 'orders/upi', $request->only(['kind', 'product', 'client_id', 'reference', 'upi_app', 'transaction_date', 'birth_date', 'birth_time', 'birth_place']), $receipt ? ['receipt' => $receipt] : []);
            if ($request->expectsJson()) {
                return $result;
            }

            return $result->isSuccessful()
                ? redirect(match ($request->input('kind')) { 'boost' => '/my-boosts', 'astrology' => '/astrology', default => '/billing' })->with('success', 'Payment submitted for review.')
                : back()->with('error', $this->message(['data' => json_decode($result->getContent(), true)]));
        }
        if ($action === 'conversation-message') {
            $data['client_id'] = Str::uuid()->toString();
            $path = 'conversations/'.$request->input('conversation_id').'/messages';

            return $this->call($request, $api, 'POST', $path, $data);
        }
        if ($action === 'visit') {
            return $this->call($request, $api, 'POST', 'profiles/'.$request->input('profile_id').'/visit');
        }
        if ($action === 'deactivate') {
            return $this->call($request, $api, 'POST', 'profile/me/deactivate');
        }
        if ($action === 'resume') {
            return $this->call($request, $api, 'POST', 'profile/me/resume');
        }

        if (! isset($paths[$action])) {
            abort(404);
        }

        [$method, $path] = $paths[$action];
        if (! session('matrimony.member_token')) {
            return redirect('/login');
        }

        return $this->call($request, $api, $method, $path, $data);
    }

    private function cashfree(string $action, Request $request, InternalApi $api)
    {
        if (! session('matrimony.member_token')) {
            return redirect('/login');
        }

        if ($action === 'cashfree-confirm') {
            $data = $request->validate(['order' => ['required', 'ulid']]);
            $result = $api->request('POST', 'orders/cashfree/'.$data['order'].'/confirm');
            if (! $result['ok']) {
                return back()->with('error', $this->message($result));
            }

            return match ($result['data']['status'] ?? null) {
                'paid' => redirect('/billing')->with('success', 'Payment confirmed. Your purchase is available.'),
                'expired' => redirect('/billing')->with('error', 'This checkout expired. Start a new checkout to pay.'),
                default => back()->with('error', 'Payment is pending. If you already paid, check the status again before retrying.'),
            };
        }

        $result = $api->request('POST', 'orders/cashfree', $request->only(['kind', 'product', 'phone', 'client_id']));
        if (! $result['ok']) {
            return back()->withInput($request->only(['kind', 'product', 'client_id']))->with('error', $this->message($result));
        }

        if (($result['data']['status'] ?? null) === 'paid') {
            return redirect('/billing')->with('success', 'Payment confirmed. Your purchase is available.');
        }

        if (blank($result['data']['payment_session_id'] ?? null)) {
            return back()->with('error', 'This checkout is no longer available. Start a new checkout to pay.');
        }

        return response()->view('web.cashfree-checkout', ['checkout' => $result['data']])
            ->header('Cache-Control', 'no-store');
    }

    private function login(Request $request, InternalApi $api)
    {
        $result = $api->request('POST', 'auth/login', $request->only(['email', 'password']));
        if (! $result['ok']) {
            return back()->withInput($request->except(['password']))->with('error', $this->message($result));
        }

        $this->startMemberSession($request, $result['data']['token']);

        return redirect($this->safeNext($request->input('next'), '/dashboard'))->with('success', 'You are signed in.');
    }

    private function register(Request $request, InternalApi $api)
    {
        $result = $api->request('POST', 'auth/register', $request->only(['name', 'email', 'mobile']));
        if (! $result['ok']) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->with('error', $this->message($result));
        }

        session([
            'matrimony.registration_challenge' => $result['data']['challenge_id'],
            'matrimony.registration_channel' => $result['data']['channel'] ?? 'sms',
        ]);

        return redirect('/register/verify')->with('success', 'Your verification code has been sent.');
    }

    private function verifyRegistration(Request $request, InternalApi $api)
    {
        $challenge = session('matrimony.registration_challenge');
        if (! $challenge) {
            return redirect('/register')->with('error', 'Start registration again to request a new verification code.');
        }

        $proof = session('matrimony.sms_proof');
        if (! $proof) {
            $check = $api->request('POST', 'auth/check-sms', [
                'challenge_id' => $challenge,
                'sms_code' => $request->input('sms_code'),
            ]);
            if (! $check['ok']) {
                return back()->with('error', $this->message($check));
            }
            $proof = $check['data']['sms_proof'] ?? null;
            abort_unless(is_string($proof) && $proof !== '', 502, 'The verification service did not return a proof token.');
            session(['matrimony.sms_proof' => $proof]);
            if ($request->route('action') === 'verify-registration' && ! $request->filled('password')) {
                return redirect('/register/password')->with('success', 'Your contact details are verified.');
            }
        }

        $result = $api->request('POST', 'auth/verify-otp', [
            'challenge_id' => $challenge,
            'sms_proof' => $proof,
            'password' => $request->input('password'),
            'password_confirmation' => $request->input('password_confirmation'),
        ]);
        if (! $result['ok']) {
            return back()->withInput($request->except(['password', 'password_confirmation', 'code', 'sms_code']))
                ->with('error', $this->message($result));
        }

        $request->session()->forget([
            'matrimony.registration_challenge',
            'matrimony.registration_channel',
            'matrimony.sms_proof',
        ]);
        $this->startMemberSession($request, $result['data']['token']);

        return redirect('/dashboard')->with('success', 'Your account is ready. Complete your profile to get started.');
    }

    private function logout(Request $request, InternalApi $api)
    {
        $result = $api->request('POST', 'auth/logout');
        $request->session()->forget('matrimony.member_token');
        $request->session()->regenerateToken();

        return redirect('/')->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok'] ? 'You are signed out.' : 'You are signed out on this device. The service could not revoke the previous token.',
        );
    }

    private function call(Request $request, InternalApi $api, string $method, string $path, array $data = [], array $files = [])
    {
        $result = $api->request($method, $path, $data, $files);
        if (! $result['ok']) {
            if ($result['status'] === 401) {
                $request->session()->forget('matrimony.member_token');

                return redirect('/login')->with('error', 'Your session expired. Please sign in again.');
            }

            return back()->withInput($request->except(['password', 'password_confirmation', 'sms_code', 'code']))
                ->with('error', $this->message($result));
        }

        $message = $result['data']['message'] ?? 'Your changes have been saved.';

        if ($path === 'profile/me' && isset($data['step'])) {
            if (($result['data']['status'] ?? null) === 'pending' && (int) $data['step'] < 8) {
                return redirect('/profile')->with('success', 'Your profile changes were submitted for review.');
            }
            $submittedStep = (int) $data['step'];
            if ($submittedStep >= 8) {
                return redirect('/dashboard')->with('success', 'Your profile has been submitted for review.');
            }

            $nextStep = max($submittedStep + 1, (int) ($result['data']['next_step'] ?? $submittedStep + 1));

            return redirect('/profile?step='.$nextStep)->with('success', $message);
        }

        return back()->with('success', $message);
    }

    private function startMemberSession(Request $request, ?string $token): void
    {
        abort_unless(is_string($token) && $token !== '', 502, 'The authentication service did not return a member token.');
        $request->session()->regenerate();
        $request->session()->put('matrimony.member_token', $token);
    }

    private function safeNext(?string $next, string $fallback): string
    {
        return is_string($next) && preg_match('/\A\/(?!\/)[A-Za-z0-9\/?=_&.%+-]*\z/', $next)
            ? $next
            : $fallback;
    }

    private function message(array $result): string
    {
        $data = $result['data'] ?? [];
        if (isset($data['errors']) && is_array($data['errors'])) {
            $first = reset($data['errors']);
            if (is_array($first) && isset($first[0])) {
                return $first[0];
            }
        }

        return $data['message'] ?? 'This request could not be completed. Please try again.';
    }
}
