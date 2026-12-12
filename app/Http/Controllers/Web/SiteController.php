<?php

namespace App\Http\Controllers\Web;

use App\Services\Web\CityMap;
use App\Services\Web\InternalApi;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class SiteController
{
    public function confirmLogout(Request $request)
    {
        return $request->session()->has('matrimony.member_token')
            ? response()->view('web.sign-out')->header('Cache-Control', 'private, no-store')
            : redirect('/');
    }

    public function home(InternalApi $api)
    {
        $fetch = function () use ($api): array {
            $banners = $api->get('hero-banners');
            $profiles = $api->get('profiles/preview', ['include_cities' => 1]);

            return [
                'banners' => $banners,
                'profiles' => $profiles,
            ];
        };
        $homeData = session('matrimony.member_token') ? $fetch() : Cache::remember('web.home.cities.'.config('matrimony.brand'), now()->addSeconds(45), $fetch);
        $banners = $homeData['banners'];
        $profiles = $homeData['profiles'];

        return view('web.home', [
            'banners' => $this->records($banners['data'] ?? []),
            'profiles' => $profiles['data']['data'] ?? [],
            'cities' => CityMap::entries($profiles['data']['cities'] ?? []),
            'apiErrors' => $this->errors([$banners, $profiles]),
        ]);
    }

    public function photo(string $photo, InternalApi $api)
    {
        $response = $api->response('GET', 'public-photos/'.$photo);

        return response($response->getContent(), $response->getStatusCode(), $response->headers->all());
    }

    public function memberPhoto(string $photo, InternalApi $api)
    {
        if (! session('matrimony.member_token')) {
            abort(404);
        }

        $response = $api->response('GET', 'photos/'.$photo);
        if ($response->getStatusCode() === 401) {
            abort(404);
        }

        return response($response->getContent(), $response->getStatusCode(), $response->headers->all());
    }

    public function printProfile(Request $request, string $item, InternalApi $api)
    {
        if (! $request->session()->has('matrimony.member_token')) {
            return redirect('/login?next='.urlencode($request->getRequestUri()));
        }
        $result = $api->get('profiles/'.$item);
        if ($result['status'] === 401) {
            $request->session()->forget('matrimony.member_token');

            return redirect('/login?next='.urlencode($request->getRequestUri()));
        }
        abort_unless($result['ok'], in_array($result['status'], [403, 404, 429], true) ? $result['status'] : 503);

        $profile = $result['data'];
        $portrait = null;
        $photoPageWidth = null;
        if (! empty($profile['photo'])) {
            $photo = $api->response('GET', 'photos/'.$profile['photo']);
            if ($photo->isSuccessful() && $photo->headers->get('Content-Type') === 'image/jpeg') {
                $bytes = $photo->getContent();
                $portrait = 'data:image/jpeg;base64,'.base64_encode($bytes);
                if ($dimensions = @getimagesizefromstring($bytes)) {
                    $photoPageWidth = round(min(182, 248 * $dimensions[0] / $dimensions[1]), 2);
                }
            }
        }
        $language = $request->query('lang') === 'ta' ? 'ta' : 'en';
        $translations = $language === 'ta' ? array_replace(
            array_change_key_case(File::json(public_path('js/site-ta.json'))),
            array_change_key_case(require resource_path('print-profile-ta.php'))
        ) : [];
        $browserOnly = $language === 'ta' || preg_match('/[\x{0900}-\x{0DFF}]/u', json_encode(
            [$profile['name'] ?? '', $profile['detail'] ?? []], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )) === 1;
        $download = $request->boolean('download') && ! $browserOnly;
        $html = view('web.member-profile-print', compact(
            'profile', 'portrait', 'photoPageWidth', 'download', 'browserOnly', 'language', 'translations'
        ))->render();
        if (! $download) {
            return response($html)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }

        $pdf = new Dompdf(['isRemoteEnabled' => false, 'allowedProtocols' => ['data://' => []], 'defaultMediaType' => 'print']);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.($profile['profile_code'] ?? $item).'-Profile-A4.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function page(Request $request, InternalApi $api)
    {
        $page = (string) $request->route('page');
        if ($page === 'public-profile') {
            $result = $api->get('profiles/preview/'.$request->route('item'));
            abort_unless($result['ok'], $result['status'] === 404 ? 404 : 503);

            return response()->view('web.public-profile', ['details' => $result['data']])
                ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
        }
        $titles = [
            'login' => 'Sign in',
            'register' => 'Create your profile',
            'verify' => 'Verify your account',
            'password' => 'Create your password',
            'dashboard' => 'Your dashboard',
            'discover' => 'Discover profiles',
            'matches' => 'Your matches',
            'profile' => 'My profile',
            'preferences' => 'Partner preferences',
            'privacy' => 'Privacy settings',
            'photos' => 'Profile photos',
            'visitors' => 'Profile visitors',
            'interests' => 'Interests',
            'shortlist' => 'Shortlisted profiles',
            'messages' => 'Messages',
            'notifications' => 'Notifications',
            'billing' => 'Membership and billing',
            'boosts' => 'Profile boosts',
            'support' => 'Member support',
            'assisted' => 'Assisted matchmaking',
            'plans' => 'Membership plans',
            'boost-packages' => 'Boost packages',
            'search-listings' => 'Member search listings',
            'faq' => 'Frequently asked questions',
            'safety' => 'Safety centre',
            'events' => 'Wedding and events',
            'quote' => 'Request an event quote',
            'terms' => 'Terms of use',
            'privacy-policy' => 'Privacy policy',
            'report' => 'Report a profile',
            'profile-detail' => 'Member profile',
            'city' => 'Tamil matrimony by city',
            'listing' => 'Search listing',
        ];

        $memberPages = [
            'dashboard', 'discover', 'matches', 'profile', 'preferences', 'privacy', 'photos',
            'visitors', 'interests', 'shortlist', 'messages', 'notifications', 'billing', 'boosts',
            'support', 'assisted', 'profile-detail', 'report',
        ];

        if (in_array($page, ['verify', 'password'], true)) {
            if (! session('matrimony.registration_challenge')) {
                return redirect('/register');
            }
            if ($page === 'verify' && session('matrimony.sms_proof')) {
                return redirect('/register/password');
            }
            if ($page === 'password' && ! session('matrimony.sms_proof')) {
                return redirect('/register/verify');
            }
        }

        if (in_array($page, $memberPages, true) && ! session('matrimony.member_token')) {
            if ($page === 'support') {
                return redirect()->route('support.guest', $request->query('channel') === 'phone' ? ['channel' => 'phone'] : []);
            }

            return redirect('/login?next='.urlencode($request->getRequestUri()));
        }

        $apiData = [];
        $apiErrors = [];
        $paths = $this->apiPaths($page, $request);

        foreach ($paths as $key => [$method, $path, $query]) {
            $result = $api->request($method, $path, $query);
            $apiData[$key] = $result['data'] ?? [];
            if (! $result['ok']) {
                if ($result['status'] === 401 && in_array($page, $memberPages, true)) {
                    session()->forget('matrimony.member_token');

                    return redirect('/login?next='.urlencode($request->getRequestUri()));
                }
                if ($result['status'] === 404 && in_array($page, ['profile-detail', 'listing'], true)) {
                    abort(404);
                }
                $apiErrors[] = $this->errorMessage($result);
            }
        }

        if ($page === 'profile-detail' && isset($apiData['profile']['id'])) {
            $api->request('POST', 'profiles/'.$apiData['profile']['id'].'/visit');
        }

        return view('web.page', [
            'page' => $page,
            'title' => $titles[$page] ?? 'Tamizhan Matrimony',
            'apiData' => $apiData,
            'apiErrors' => array_values(array_unique($apiErrors)),
            'itemId' => $request->route('item'),
            'profile' => $apiData['profile'] ?? [],
            'records' => array_map(fn ($payload) => $this->records($payload), $apiData),
            'cityName' => $page === 'city' ? $this->cityName($request) : null,
            'isMember' => in_array($page, $memberPages, true),
            'formFields' => $page === 'profile'
                ? $this->profileFields($this->profileStep($apiData['profile'] ?? [], $request))
                : [],
            'nextUrl' => $request->query('next'),
        ]);
    }

    private function cityName(Request $request): string
    {
        $city = $request->route('city');
        if ($city === 'by-city') {
            $name = $request->query('name');
            abort_unless(is_string($name) && filled($name) && mb_strlen($name) <= 80, 404);

            return $name;
        }

        return ucwords(str_replace('-', ' ', $city));
    }

    private function profileStep(array $profile, Request $request): int
    {
        if (($profile['status'] ?? null) === 'approved' && $request->boolean('edit')) {
            return max(1, min(5, (int) $request->query('step', 1)));
        }
        $next = max(1, min(8, (int) ($profile['next_step'] ?? 1)));
        $requested = (int) $request->query('step', $next);

        return max(1, min($next, min(8, $requested)));
    }

    private function apiPaths(string $page, Request $request): array
    {
        $filters = $request->only([
            'city', 'age_min', 'age_max', 'gender', 'religion', 'mother_tongue',
            'marriage_status', 'education', 'occupation', 'cursor',
        ]);

        return match ($page) {
            'dashboard' => [
                'profile' => ['GET', 'profile/me', []],
                'matches' => ['GET', 'matches/daily', []],
                'orders' => ['GET', 'orders', []],
                'notifications' => ['GET', 'notifications', []],
                'visitors' => ['GET', 'profile/me/visitors', ['summary' => 1]],
                'interests' => ['GET', 'interests', ['summary' => 1]],
            ],
            'discover' => [
                'results' => ['GET', 'profiles/search', $filters + ['include_own_profile' => 1]],
                'saved_searches' => ['GET', 'saved-searches', []],
            ],
            'matches' => ['results' => ['GET', 'matches', $request->only(['mode'])]],
            'profile', 'preferences', 'privacy' => [
                'profile' => ['GET', 'profile/me', []],
                ...($page === 'privacy' ? [
                    'blocks' => ['GET', 'profile/me/blocks', []],
                    'visitors' => ['GET', 'profile/me/visitors', []],
                ] : []),
            ],
            'photos' => ['photos' => ['GET', 'photos', []]],
            'visitors' => ['visitors' => ['GET', 'profile/me/visitors', []]],
            'interests' => ['interests' => ['GET', 'interests', []]],
            'shortlist' => ['shortlist' => ['GET', 'shortlists', []]],
            'messages' => $request->route('item')
                ? ['thread' => ['GET', 'conversations/'.$request->route('item').'/messages', $request->only(['before'])]]
                : ['conversations' => ['GET', 'conversations', []]],
            'notifications' => ['notifications' => ['GET', 'notifications', []]],
            'billing' => [
                'orders' => ['GET', 'orders', []],
                'plans' => ['GET', 'plans', []],
                'boost_packages' => ['GET', 'boost-packages', []],
            ],
            'boosts' => [
                'boosts' => ['GET', 'boosts', []],
                'packages' => ['GET', 'boost-packages', []],
                'orders' => ['GET', 'orders', []],
            ],
            'support' => ['tickets' => ['GET', 'support/tickets', []]],
            'assisted' => ['assisted' => ['GET', 'assisted', []]],
            'plans' => ['plans' => ['GET', 'plans', []]],
            'boost-packages' => ['packages' => ['GET', 'boost-packages', []]],
            'search-listings' => ['listings' => ['GET', 'search-listings', []]],
            'profile-detail' => [
                'profile' => ['GET', 'profiles/'.$request->route('item'), []],
            ],
            'listing' => [
                'listing' => ['GET', 'search-listings/'.$request->route('item'), []],
            ],
            'city' => ['profiles' => ['GET', 'profiles/preview', ['city' => $this->cityName($request)]]],
            default => [],
        };
    }

    private function profileFields(int $step): array
    {
        $cities = ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli', 'Kanchipuram', 'Tiruvannamalai', 'Villupuram', 'Chengalpattu', 'Thiruvallur', 'Bengaluru', 'Delhi', 'Erode', 'Hosur', 'Hyderabad', 'Karur', 'Kochi', 'Mumbai', 'Nagercoil', 'Puducherry', 'Thanjavur', 'Thoothukudi', 'Tiruppur', 'Vellore'];
        $languages = ['Tamil', 'Telugu', 'Malayalam', 'Kannada', 'Urdu', 'Hindi', 'English', 'Bengali', 'Gujarati', 'Marathi', 'Punjabi', 'Sourashtra', 'Tulu'];
        $communities = \App\Modules\Profile\PublicPreview::COMMUNITY_OPTIONS;
        $education = ['Secondary school', 'Higher secondary school', 'Diploma', 'B.A.', 'B.Com.', 'B.Sc.', 'B.E.', 'B.Tech.', 'BBA', 'BCA', 'Bachelor’s degree', 'M.A.', 'M.Com.', 'M.Sc.', 'M.E.', 'M.Tech.', 'MBA', 'MCA', 'Master’s degree', 'PhD / Doctorate'];
        $occupations = ['Business owner', 'Doctor', 'Engineer', 'Govt/Central Govt Staff', 'IT professional', 'Lawyer', 'Nurse', 'Self-employed', 'Software Engineer', 'Student', 'Teacher', 'Homemaker', 'Retired', 'Not currently working'];
        $ages = array_combine(range(config('matrimony.minimum_age'), 80), range(config('matrimony.minimum_age'), 80));
        $siblings = ['none' => 'None', 'one_elder' => '1 elder', 'one_younger' => '1 younger', 'two' => '2', 'three' => '3', 'four_plus' => '4 or more'];
        $familyOptions = \App\Modules\Profile\PublicPreview::FAMILY_OPTIONS;
        $lifestyleOptions = ['simple' => 'Simple and traditional', 'modern' => 'Modern and progressive', 'balanced' => 'Balanced lifestyle', 'family_oriented' => 'Family-oriented', 'career_focused' => 'Career-focused', 'spiritual' => 'Spiritual', 'fitness' => 'Health and fitness conscious', 'travel' => 'Enjoys travel', 'other' => 'Other'];
        $interestOptions = ['reading' => 'Reading', 'music' => 'Music', 'movies' => 'Movies', 'cooking' => 'Cooking', 'travel' => 'Travel', 'sports' => 'Sports', 'fitness' => 'Fitness', 'photography' => 'Photography', 'arts' => 'Arts and crafts', 'volunteering' => 'Volunteering', 'nature' => 'Nature', 'other' => 'Other'];
        $choice = fn (array $items) => array_combine($items, $items);

        return match ($step) {
            1 => [
                ['name' => 'display_name', 'label' => 'First or preferred name', 'type' => 'text', 'required' => true],
                ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'required' => true],
                ['name' => 'gender', 'label' => 'Gender', 'type' => 'select', 'required' => true, 'options' => ['woman' => 'Woman', 'man' => 'Man', 'nonbinary' => 'Non-binary', 'undisclosed' => 'Prefer not to say']],
            ],
            2 => [
                ['name' => 'mother_tongue', 'label' => 'Mother tongue', 'type' => 'select', 'options' => $choice($languages)],
                ['name' => 'religion', 'label' => 'Religion', 'type' => 'select', 'options' => $choice(['Hindu', 'Muslim', 'Christian', 'Sikh', 'Buddhist', 'Jain', 'No religion'])],
                ['name' => 'community', 'label' => 'Community', 'type' => 'select', 'options' => $communities],
                ['name' => 'sub_community', 'label' => 'Sub Community', 'type' => 'text'],
            ],
            3 => [
                ['name' => 'city', 'label' => 'City', 'type' => 'select', 'required' => true, 'options' => $choice($cities)],
                ['name' => 'marriage_status', 'label' => 'Marriage status', 'type' => 'select', 'options' => $choice(['Never married', 'Divorced', 'Widowed', 'Separated'])],
                ['name' => 'education', 'label' => 'Education', 'type' => 'select', 'options' => $choice($education)],
                ['name' => 'occupation', 'label' => 'Occupation', 'type' => 'select', 'options' => $choice($occupations)],
            ],
            4 => [
                ['name' => 'father_name', 'label' => 'Father’s name', 'type' => 'text'],
                ['name' => 'mother_name', 'label' => 'Mother’s name', 'type' => 'text'],
                ['name' => 'brothers', 'label' => 'Brothers', 'type' => 'select', 'options' => $siblings],
                ['name' => 'sisters', 'label' => 'Sisters', 'type' => 'select', 'options' => $siblings],
                ['name' => 'permanent_address', 'label' => 'Permanent address', 'type' => 'textarea'],
                ['name' => 'residential_address', 'label' => 'Current address', 'type' => 'textarea'],
                ['name' => 'family_summary', 'label' => 'Family background', 'type' => 'multi', 'options' => $familyOptions],
                ['name' => 'lifestyle_summary', 'label' => 'Lifestyle', 'type' => 'multi', 'options' => $lifestyleOptions],
                ['name' => 'diet', 'label' => 'Diet', 'type' => 'select', 'options' => ['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'nonvegetarian' => 'Non-vegetarian']],
                ['name' => 'interests', 'label' => 'Interests', 'type' => 'multi', 'options' => $interestOptions],
            ],
            5 => [
                ['name' => 'birth_time', 'label' => 'Time of birth', 'type' => 'time'],
                ['name' => 'birth_city', 'label' => 'City of birth', 'type' => 'select', 'options' => $choice([...$cities, 'Other'])],
                ['name' => 'nakshatra', 'label' => 'Star (Nakshatra)', 'type' => 'select', 'options' => \App\Modules\Matchmaking\BirthOptions::STARS],
                ['name' => 'rasi', 'label' => 'Rasi', 'type' => 'select', 'options' => \App\Modules\Matchmaking\BirthOptions::RASIS],
                ['name' => 'nakshatra_pada', 'label' => 'Padham', 'type' => 'select', 'options' => \App\Modules\Matchmaking\BirthOptions::PADAMS],
            ],
            6 => [
                ['name' => 'discoverable', 'label' => 'Profile visibility', 'type' => 'select', 'required' => true, 'options' => ['0' => 'Keep my profile hidden', '1' => 'Show my profile to approved members']],
            ],
            7 => [
                ['name' => 'age_min', 'label' => 'Minimum preferred age', 'type' => 'select', 'options' => $ages],
                ['name' => 'age_max', 'label' => 'Maximum preferred age', 'type' => 'select', 'options' => $ages],
                ['name' => 'preferred_city', 'label' => 'Preferred cities', 'type' => 'multi', 'options' => $choice($cities)],
                ['name' => 'preferred_education', 'label' => 'Preferred education', 'type' => 'multi', 'options' => $choice($education)],
                ['name' => 'preferred_occupation', 'label' => 'Preferred occupation', 'type' => 'multi', 'options' => $choice($occupations)],
                ['name' => 'preferred_language', 'label' => 'Preferred language', 'type' => 'multi', 'options' => $choice($languages)],
                ['name' => 'preferred_diet', 'label' => 'Preferred diet', 'type' => 'multi', 'options' => ['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'nonvegetarian' => 'Non-vegetarian']],
            ],
            default => [['name' => 'consent', 'label' => 'I am creating my own profile and consent to submitting it for moderation.', 'type' => 'checkbox', 'required' => true]],
        };
    }

    private function records(array $payload): array
    {
        if (isset($payload['data']) && is_array($payload['data'])) {
            return $payload['data'];
        }
        foreach (['plans', 'packages', 'profiles', 'orders', 'tickets'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return $payload[$key];
            }
        }

        return array_is_list($payload) ? $payload : [];
    }

    private function errors(array $results): array
    {
        return array_values(array_unique(array_map(
            fn ($result) => $this->errorMessage($result),
            array_filter($results, fn ($result) => ! ($result['ok'] ?? false)),
        )));
    }

    private function errorMessage(array $result): string
    {
        return $result['data']['message'] ?? 'This section is temporarily unavailable. Please try again.';
    }
}
