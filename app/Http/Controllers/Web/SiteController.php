<?php

namespace App\Http\Controllers\Web;

use App\Services\Web\InternalApi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;

class SiteController
{
    public function home(InternalApi $api)
    {
        $homeData = Cache::remember('web.home.'.config('matrimony.brand'), now()->addSeconds(45), function () use ($api): array {
            $banners = $api->get('hero-banners');
            $profiles = $api->get('profiles/preview');

            return [
                'banners' => $banners,
                'profiles' => $profiles,
            ];
        });
        $banners = $homeData['banners'];
        $profiles = $homeData['profiles'];

        return view('web.home', [
            'banners' => $this->records($banners['data'] ?? []),
            'profiles' => $profiles['data']['data'] ?? [],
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

    public function page(Request $request, InternalApi $api)
    {
        $page = (string) $request->route('page');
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
            'cityName' => $request->route('city')
                ? ucwords(str_replace('-', ' ', $request->route('city')))
                : null,
            'isMember' => in_array($page, $memberPages, true),
            'formFields' => $page === 'profile'
                ? $this->profileFields($this->profileStep($apiData['profile'] ?? [], $request))
                : [],
            'nextUrl' => $request->query('next'),
        ]);
    }

    private function profileStep(array $profile, Request $request): int
    {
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
            ],
            'discover' => [
                'results' => ['GET', 'profiles/search', $filters],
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
            'city' => ['profiles' => ['GET', 'profiles/preview', ['city' => ucwords(str_replace('-', ' ', $request->route('city')))]]],
            default => [],
        };
    }

    private function profileFields(int $step): array
    {
        $cities = ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tirunelveli', 'Kanchipuram', 'Tiruvannamalai', 'Villupuram', 'Chengalpattu', 'Thiruvallur', 'Bengaluru', 'Delhi', 'Erode', 'Hosur', 'Hyderabad', 'Karur', 'Kochi', 'Mumbai', 'Nagercoil', 'Puducherry', 'Thanjavur', 'Thoothukudi', 'Tiruppur', 'Vellore'];
        $languages = ['Tamil', 'Telugu', 'Malayalam', 'Kannada', 'Urdu', 'Hindi', 'English', 'Bengali', 'Gujarati', 'Marathi', 'Punjabi', 'Sourashtra', 'Tulu'];
        $communities = [
            'agamudiyar' => 'Agamudayar',
            'brahmin' => 'Brahmin',
            'chettiar' => 'Chettiar',
            'devanga' => 'Devanga',
            'gounder' => 'Gounder',
            'isai_vellalar' => 'Isai Vellalar',
            'kallar' => 'Kallar',
            'konar' => 'Konar / Yadava',
            'kongu_vellalar' => 'Kongu Vellalar',
            'mudaliar' => 'Mudaliar',
            'naidu' => 'Naidu',
            'nadar' => 'Nadar',
            'paraiyar' => 'Paraiyar',
            'pillai' => 'Pillai',
            'reddiar' => 'Reddiar',
            'sc' => 'Scheduled Caste',
            'st' => 'Scheduled Tribe',
            'thevar' => 'Thevar / Maravar',
            'vanniyar' => 'Vanniyar',
            'vishwakarma' => 'Vishwakarma',
            'vellalar' => 'Vellalar',
            'other' => 'Other',
            'prefer_not_to_say' => 'Prefer not to say',
        ];
        $education = ['Secondary school', 'Higher secondary school', 'Diploma', 'B.A.', 'B.Com.', 'B.Sc.', 'B.E.', 'B.Tech.', 'BBA', 'BCA', 'Bachelor’s degree', 'M.A.', 'M.Com.', 'M.Sc.', 'M.E.', 'M.Tech.', 'MBA', 'MCA', 'Master’s degree', 'PhD / Doctorate'];
        $occupations = ['Business owner', 'Doctor', 'Engineer', 'Govt/Central Govt Staff', 'IT professional', 'Lawyer', 'Nurse', 'Self-employed', 'Software Engineer', 'Student', 'Teacher', 'Homemaker', 'Retired', 'Not currently working'];
        $ages = array_combine(range(config('matrimony.minimum_age'), 80), range(config('matrimony.minimum_age'), 80));
        $siblings = ['none' => 'None', 'one_elder' => '1 elder', 'one_younger' => '1 younger', 'two' => '2', 'three' => '3', 'four_plus' => '4 or more'];
        $familyOptions = ['close_knit' => 'Close-knit family', 'traditional' => 'Traditional family', 'modern' => 'Modern family', 'well_educated' => 'Well-educated family', 'professionals' => 'Professional family', 'business_family' => 'Business family', 'middle_class' => 'Middle-class family', 'upper_middle_class' => 'Upper-middle-class family', 'other' => 'Other'];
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
