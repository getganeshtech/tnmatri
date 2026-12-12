<?php

namespace Tests\Feature;

use App\Filament\Resources\ProfileDirectoryResource\Pages\EditProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\ListProfiles;
use App\Filament\Resources\ProfileDirectoryResource\Pages\PoruthamProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\PrintProfile;
use App\Filament\Resources\ProfileDirectoryResource\Pages\ViewProfile;
use App\Filament\Resources\ProfileResource\Pages\ReviewProfiles;
use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Authentication\RegistrationCode;
use App\Modules\Brand\Brand;
use App\Modules\CMS\MailChannel;
use App\Modules\Profile\Moderation;
use App\Modules\Profile\Photo;
use App\Modules\Profile\Profile;
use App\Modules\Search\SavedSearchAlerts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class MemberFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'example-passphrase-42';

    public function test_email_code_creation_verification_and_token_revocation(): void
    {
        $this->seed();
        $email = 'synthetic@example.test';
        $response = $this->postJson('/api/v1/auth/register', ['email' => $email], $this->brand())
            ->assertAccepted()->assertJsonStructure(['challenge_id'])->assertJsonPath('sms_required', false);
        $challenge = $response->json('challenge_id');
        $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame($email, $message->getTo()[0]->getAddress());
        preg_match('/\b[0-9]{6}\b/', $message->getTextBody(), $matches);
        $this->assertNotEquals($matches[0], RegistrationCode::findOrFail($challenge)->digest);

        $payload = [
            'challenge_id' => $challenge, 'code' => $matches[0],
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ];
        $this->postJson('/api/v1/auth/verify-otp', $payload, $this->brand('indianmatrimony'))->assertUnprocessable();
        $token = $this->postJson('/api/v1/auth/verify-otp', $payload, $this->brand())
            ->assertCreated()->assertJsonStructure(['token', 'expires_in'])->json('token');
        $this->postJson('/api/v1/auth/verify-otp', $payload, $this->brand())->assertUnprocessable();

        $this->asToken('GET', '/api/v1/profile/me', $token)->assertOk()->assertJsonPath('email', $email)->assertJsonPath('id', null);
        $this->asToken('GET', '/api/v1/profile/me', $token, brand: 'indianmatrimony')->assertForbidden();
        $this->asToken('POST', '/api/v1/auth/logout', $token)->assertNoContent();
        $this->asToken('GET', '/api/v1/profile/me', $token)->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD], $this->brand())
            ->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD], $this->brand('indianmatrimony'))
            ->assertUnprocessable();
    }

    public function test_registration_sends_otp_through_the_account_email_channel(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        MailChannel::create([
            'brand_id' => $brand->id, 'name' => 'Account email', 'transport' => 'resend', 'category' => 'account',
            'from_address' => 'account@example.test', 'credentials' => ['secret' => 'synthetic-token'], 'enabled' => true,
        ]);
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        Http::preventStrayRequests();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'test-delivery'])]);

        $email = 'otp-channel@example.test';
        $challenge = $this->postJson('/api/v1/auth/register', ['email' => $email], $this->brand())
            ->assertAccepted()->assertJsonPath('channel', 'email')->json('challenge_id');

        [$request] = Http::recorded()->sole();
        $this->assertSame('account@example.test', $request['from']);
        $this->assertSame([$email], $request['to']);
        $this->assertSame(1, preg_match('/\b[0-9]{6}\b/', $request['text'], $matches));
        $this->assertSame(RegistrationCode::digest($challenge, $matches[0]), RegistrationCode::findOrFail($challenge)->digest);
    }

    public function test_registration_uses_sms_only_and_saves_verified_mobile_privately(): void
    {
        $this->seed();
        $this->configureSmsGateway();
        config(['matrimony.sms.route' => '2', 'matrimony.sms.message' => 'Dear Customer,{code} is your verification code -TESTID']);
        Http::fake(['https://site.ping4sms.com/api/smsapi?*' => Http::response('32961147', 200, ['Content-Type' => 'text/html'])]);
        $details = ['email' => 'web-signup@example.test', 'name' => 'தமிழ்'];
        $this->postJson('/api/v1/auth/register', $details, $this->brand())->assertJsonValidationErrors('mobile');
        $this->postJson('/api/v1/auth/register', $details + ['mobile' => '1234'], $this->brand())->assertJsonValidationErrors('mobile');
        $challenge = $this->postJson('/api/v1/auth/register', $details + ['mobile' => '98765 43210'], $this->brand())
            ->assertAccepted()->assertJsonPath('sms_required', true)->json('challenge_id');
        $this->assertDatabaseCount('users', 0);
        $this->assertStringNotContainsString('9876543210', DB::table('otp_requests')->where('id', $challenge)->value('registration_details'));
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
        [$smsRequest] = Http::recorded()->sole();
        $this->assertSame('GET', $smsRequest->method());
        parse_str(parse_url($smsRequest->url(), PHP_URL_QUERY), $query);
        $this->assertSame('test-key', $query['key']);
        $this->assertSame('2', $query['route']);
        $this->assertSame('9876543210', $query['number']);
        $this->assertSame('TESTID', $query['sender']);
        $this->assertSame('test-template', $query['templateid']);
        $this->assertSame(1, preg_match('/\ADear Customer,([0-9]{6}) is your verification code -TESTID\z/', $query['sms'], $smsMatches));
        $smsCode = $smsMatches[1];
        $this->assertNotSame($smsCode, RegistrationCode::findOrFail($challenge)->digest);
        $payload = [
            'challenge_id' => $challenge,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ];
        $this->postJson('/api/v1/auth/verify-otp', $payload, $this->brand())->assertUnprocessable();
        $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => $smsCode], $this->brand())->assertUnprocessable();
        $wrongCode = $smsCode === '000000' ? '000001' : '000000';
        $this->postJson('/api/v1/auth/verify-otp', $payload + ['sms_code' => $wrongCode], $this->brand())->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
        $token = $this->postJson('/api/v1/auth/verify-otp', $payload + ['sms_code' => $smsCode], $this->brand())
            ->assertCreated()->json('token');
        $user = User::where('email', $details['email'])->sole();
        $this->assertSame('+919876543210', $user->mobile);
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertNull($user->email_verified_at);
        $this->assertStringNotContainsString('9876543210', $user->getRawOriginal('mobile'));
        $this->assertNull(RegistrationCode::findOrFail($challenge)->registration_details);
        $this->assertNull(RegistrationCode::findOrFail($challenge)->sms_digest);
        $publicId = $user->profile()->sole()->public_id;
        $this->asToken('GET', '/api/v1/profile/me', $token)->assertOk()
            ->assertJsonPath('id', $publicId)
            ->assertJsonPath('answers.1.display_name', $details['name'])
            ->assertJsonPath('next_step', 1)
            ->assertJsonMissingPath('mobile');
        $this->asToken('PATCH', '/api/v1/profile/me', $token, [
            'step' => 1, 'display_name' => $details['name'], 'date_of_birth' => '1995-01-01', 'gender' => 'undisclosed',
        ])->assertOk()->assertJsonPath('id', $publicId);
        $this->postJson('/api/v1/auth/login', ['email' => $details['email'], 'password' => self::PASSWORD], $this->brand())
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_previously_issued_sms_code_can_finish_signup_without_email_code(): void
    {
        $this->seed();
        $challenge = Str::uuid()->toString();
        RegistrationCode::create([
            'id' => $challenge, 'brand_id' => Brand::where('slug', 'tamizhan')->sole()->id,
            'email' => 'existing-challenge@example.test', 'registration_details' => ['name' => 'Sample', 'mobile' => '+919876543210'],
            'digest' => RegistrationCode::digest($challenge, '123456'),
            'sms_digest' => RegistrationCode::digest($challenge, 'sms:654321'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $this->postJson('/api/v1/auth/verify-otp', [
            'challenge_id' => $challenge, 'sms_code' => '654321',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->brand())->assertCreated();
    }

    public function test_sms_can_be_verified_before_password_setup_with_a_single_use_proof(): void
    {
        $this->seed();
        $challenge = (string) Str::uuid();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        RegistrationCode::create([
            'id' => $challenge, 'brand_id' => $brand->id, 'email' => 'sms-proof@example.test',
            'registration_details' => ['name' => 'Sample', 'mobile' => '+919876543210'],
            'digest' => RegistrationCode::digest($challenge, 'sms:012345'), 'expires_at' => now()->addMinutes(10),
        ]);
        $check = ['challenge_id' => $challenge, 'sms_code' => '012345'];
        $this->postJson('/api/v1/auth/check-sms', $check, $this->brand('indianmatrimony'))->assertUnprocessable();
        $this->postJson('/api/v1/auth/check-sms', array_replace($check, ['sms_code' => '654321']), $this->brand())->assertUnprocessable();
        $proof = $this->postJson('/api/v1/auth/check-sms', $check, $this->brand())->assertOk()->json('sms_proof');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $proof);
        $this->assertNotSame($proof, RegistrationCode::findOrFail($challenge)->sms_proof_digest);
        $this->postJson('/api/v1/auth/check-sms', $check, $this->brand())->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);

        $password = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->postJson('/api/v1/auth/verify-otp', $check + $password, $this->brand())->assertUnprocessable();
        $finish = ['challenge_id' => $challenge, 'sms_proof' => $proof] + $password;
        $token = $this->postJson('/api/v1/auth/verify-otp', $finish, $this->brand())->assertCreated()->json('token');
        $this->postJson('/api/v1/auth/verify-otp', $finish, $this->brand())->assertUnprocessable();
        $profile = User::where('email', 'sms-proof@example.test')->sole()->profile()->sole();
        $this->assertMatchesRegularExpression('/^TN-MAT-[0-9]{8}$/', $profile->profile_code);
        $this->asToken('GET', '/api/v1/profile/me', $token)->assertJsonPath('profile_code', $profile->profile_code);
    }

    public function test_failed_sms_delivery_leaves_no_usable_registration_challenge(): void
    {
        $this->seed();
        $this->configureSmsGateway();
        config(['matrimony.sms.route' => '2']);
        Http::fake(['https://site.ping4sms.com/api/smsapi?*' => Http::response('103', 200, ['Content-Type' => 'text/html'])]);

        $this->postJson('/api/v1/auth/register', [
            'email' => 'failed-signup@example.test', 'name' => 'Sample', 'mobile' => '9876543210',
        ], $this->brand())->assertServiceUnavailable()->assertJsonMissingPath('challenge_id');

        $this->assertDatabaseCount('otp_requests', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_both_channel_uses_sms_only_when_production_email_mailer_only_logs(): void
    {
        $this->seed();
        Brand::where('slug', 'tamizhan')->update(['otp_method' => 'both']);
        $this->configureSmsGateway();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log', 'matrimony.sms.route' => '2']);
        Http::fake(['https://site.ping4sms.com/api/smsapi?*' => Http::response('32961147', 200, ['Content-Type' => 'text/html'])]);
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'email' => 'both-channel@example.test', 'name' => 'Sample', 'mobile' => '9876543210',
        ], $this->brand())->assertAccepted()->assertJsonPath('channel', 'sms')->assertJsonPath('sms_required', true);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_requests', 1);
    }

    public function test_both_channel_reports_failure_when_sms_fails_and_email_only_logs(): void
    {
        $this->seed();
        Brand::where('slug', 'tamizhan')->update(['otp_method' => 'both']);
        $this->configureSmsGateway();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log', 'matrimony.sms.route' => '2']);
        Http::fake(['https://site.ping4sms.com/api/smsapi?*' => Http::response('103', 200, ['Content-Type' => 'text/html'])]);
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'email' => 'failed-both@example.test', 'name' => 'Sample', 'mobile' => '9876543210',
        ], $this->brand())->assertServiceUnavailable()->assertJsonMissingPath('challenge_id');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_requests', 0);
        $this->assertDatabaseCount('users', 0);
    }

    private function configureSmsGateway(): void
    {
        Http::preventStrayRequests();
        config(['matrimony.sms' => [
            'driver' => 'ping4sms', 'key' => 'test-key', 'sender' => 'TESTID',
            'template_id' => 'test-template', 'message' => 'Your registration code is {code}.',
        ]]);
    }

    public function test_expired_and_exhausted_codes_create_no_accounts(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        foreach (['expired' => now()->subMinute(), 'valid' => now()->addMinutes(10)] as $kind => $expires) {
            $challenge = Str::uuid()->toString();
            RegistrationCode::create([
                'id' => $challenge, 'brand_id' => $brand->id, 'email' => 'synthetic@example.test',
                'digest' => RegistrationCode::digest($challenge, '123456'),
                'expires_at' => $expires, 'attempts' => $kind === 'expired' ? 0 : 4,
            ]);
            $payload = ['challenge_id' => $challenge, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
            if ($kind === 'valid') {
                $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '654321'], $this->brand())->assertUnprocessable();
                $this->assertSame(5, RegistrationCode::findOrFail($challenge)->attempts);
            }
            $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '123456'], $this->brand())->assertUnprocessable();
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_wizard_requires_age_order_and_self_consent_and_saves_private_answers(): void
    {
        $this->seed();
        $user = $this->member('member@example.test');
        $token = $user->createToken('member', ['member'])->plainTextToken;
        $this->asToken('PATCH', '/api/v1/profile/me', $token, ['step' => 8, 'consent' => true])->assertUnprocessable();
        $this->asToken('PATCH', '/api/v1/profile/me', $token, [
            'step' => 1, 'display_name' => 'Sample', 'gender' => 'woman', 'date_of_birth' => now()->subYears(20)->toDateString(),
        ])->assertJsonValidationErrors('date_of_birth');
        $steps = [
            1 => ['display_name' => 'Sample', 'gender' => 'woman', 'date_of_birth' => '1995-01-01'],
            2 => ['community' => 'Synthetic group'],
            3 => ['city' => 'Chennai', 'occupation' => 'Designer'],
            4 => [], 5 => [], 6 => ['discoverable' => true], 7 => ['preferred_city' => ['Chennai', 'Madurai']],
        ];
        foreach ($steps as $step => $fields) {
            $this->asToken('PATCH', '/api/v1/profile/me', $token, ['step' => $step] + $fields)
                ->assertOk()->assertJsonPath('next_step', $step + 1);
        }
        $this->asToken('PATCH', '/api/v1/profile/me', $token, ['step' => 8, 'consent' => false])->assertUnprocessable();
        $this->asToken('PATCH', '/api/v1/profile/me', $token, ['step' => 8, 'consent' => true])
            ->assertOk()->assertJsonPath('status', 'pending');
        $this->asToken('GET', '/api/v1/profiles/search', $token)->assertForbidden();
        $this->assertStringNotContainsString('Synthetic group', DB::table('profiles')->value('answers'));
        $this->asToken('GET', '/api/v1/profile/me', $token)->assertJsonPath('answers.2.community', 'Synthetic group')
            ->assertJsonPath('answers.7.preferred_city', ['Chennai', 'Madurai']);
    }

    public function test_search_enforces_brand_visibility_and_blocks_and_returns_only_public_fields(): void
    {
        $this->seed();
        $viewer = $this->member('viewer@example.test');
        $this->profile($viewer);
        $visibleMember = $this->member('visible@example.test');
        $visible = $this->profile($visibleMember);
        $this->profile($this->member('hidden@example.test'), ['discoverable' => false]);
        $this->profile($this->member('pending@example.test'), ['status' => 'pending']);
        $this->profile($this->member('elsewhere@example.test', 'indianmatrimony'));
        $token = $viewer->createToken('member', ['member'])->plainTextToken;
        $this->asToken('GET', '/api/v1/profiles/search?city=Chennai', $token)
            ->assertOk()->assertExactJson([
                'data' => [[
                    'id' => $visible->public_id, 'profile_code' => $visible->profile_code, 'name' => 'Sample', 'city' => 'Chennai',
                    'age' => $visible->date_of_birth->age, 'marriage_status' => null, 'education' => null, 'occupation' => null,
                    'online' => false,
                ]],
                'next_cursor' => null,
            ]);
        $this->asToken('GET', '/api/v1/profiles/'.$visible->profile_code, $token)->assertOk()->assertJsonPath('id', $visible->public_id);
        $this->asToken('GET', '/api/v1/profiles/'.$visible->public_id, $token)->assertOk()->assertJsonPath('profile_code', $visible->profile_code);

        $this->asToken('PATCH', '/api/v1/profile/me/visibility', $visibleMember->createToken('member', ['member'])->plainTextToken, ['discoverable' => false])
            ->assertOk()->assertJsonPath('answers.6.discoverable', false);
        $this->asToken('GET', '/api/v1/profiles/search', $token)->assertOk()->assertJsonCount(0, 'data');
        $this->asToken('GET', '/api/v1/profiles/'.$visible->profile_code, $token)->assertNotFound();
        $visible->refresh()->update(['discoverable' => true]);
        $this->asToken('POST', '/api/v1/profiles/'.$visible->public_id.'/block', $token)->assertNoContent();
        $this->asToken('GET', '/api/v1/profiles/search', $token)->assertOk()->assertJsonCount(0, 'data');
        $reverseToken = $visibleMember->createToken('member', ['member'])->plainTextToken;
        $this->asToken('GET', '/api/v1/profiles/search', $reverseToken)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_saved_search_alerts_notify_only_for_new_visible_matches_and_do_not_repeat(): void
    {
        $this->seed();
        $member = $this->member('alert-owner@example.test');
        $this->profile($member);
        $this->profile($this->member('older-match@example.test'), ['city' => 'Madurai']);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $search = $this->asToken('POST', '/api/v1/saved-searches', $token, ['label' => 'Madurai', 'city' => 'Madurai'])
            ->assertOk()->json('id');
        $alerts = "/api/v1/saved-searches/$search/alerts";
        $another = $this->member('another-alert-member@example.test');
        $this->profile($another);
        $anotherToken = $another->createToken('member', ['member'])->plainTextToken;
        $this->asToken('PATCH', $alerts, $anotherToken, ['enabled' => true])->assertNotFound();
        $this->travel(1)->minute();
        $this->asToken('PATCH', $alerts, $token, ['enabled' => true])->assertNoContent();
        $this->travel(1)->minute();
        $match = $this->profile($this->member('new-match@example.test'), ['status' => 'pending', 'city' => 'Madurai']);
        $this->profile($this->member('hidden-alert@example.test'), ['discoverable' => false, 'city' => 'Madurai']);
        $this->profile($this->member('foreign-alert@example.test', 'indianmatrimony'), ['city' => 'Madurai']);
        $this->profile($this->member('different-city@example.test'));
        app()->call([app(SavedSearchAlerts::class), 'deliver']);
        $this->assertDatabaseCount('notifications', 0);

        $match->update(['status' => 'approved']);
        app()->call([app(SavedSearchAlerts::class), 'deliver']);
        app()->call([app(SavedSearchAlerts::class), 'deliver']);
        $this->asToken('GET', '/api/v1/notifications', $token)->assertOk()
            ->assertJsonPath('unread', 1)->assertJsonPath('data.0.kind', 'saved_search_matches');
        $this->assertDatabaseCount('saved_search_alert_matches', 1);
        $this->asToken('PATCH', $alerts, $token, ['enabled' => false])->assertNoContent();
        $this->profile($this->member('later-alert@example.test'), ['city' => 'Madurai']);
        app()->call([app(SavedSearchAlerts::class), 'deliver']);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_visitor_history_respects_opt_in_discovery_blocking_and_retention(): void
    {
        $this->seed();
        $owner = $this->member('visited@example.test');
        $visitor = $this->member('visitor@example.test');
        $profile = $this->profile($owner);
        $visitorProfile = $this->profile($visitor);
        $ownerToken = $owner->createToken('member', ['member'])->plainTextToken;
        $visitorToken = $visitor->createToken('member', ['member'])->plainTextToken;
        $history = '/api/v1/profile/me/visitors';
        $visit = '/api/v1/profiles/'.$profile->public_id.'/visit';
        $this->asToken('PATCH', $history, $ownerToken, ['share_visits' => true])->assertNoContent();
        $this->asToken('POST', $visit, $visitorToken)->assertNoContent();
        $this->assertDatabaseCount('profile_views', 0);

        $this->asToken('PATCH', $history, $visitorToken, ['share_visits' => true])->assertNoContent();
        $this->asToken('GET', '/api/v1/profiles/'.$profile->public_id, $visitorToken)->assertOk();
        $this->assertDatabaseCount('profile_views', 0);
        $this->asToken('POST', $visit, $visitorToken)->assertNoContent();
        $this->asToken('POST', $visit, $visitorToken)->assertNoContent();
        $this->asToken('GET', $history, $ownerToken)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.profile.id', $visitorProfile->public_id);
        $this->assertDatabaseCount('profile_views', 1);
        $this->asToken('GET', $history.'?summary=1', $ownerToken)->assertExactJson(['total' => 1]);

        $visitorProfile->update(['discoverable' => false]);
        $this->asToken('GET', $history, $ownerToken)->assertOk()->assertJsonCount(0, 'data');
        $visitorProfile->update(['discoverable' => true]);
        DB::table('profile_views')->update(['visited_at' => now()->subDays(31)]);
        $this->asToken('GET', $history.'?summary=1', $ownerToken)->assertExactJson(['total' => 0]);
        $this->asToken('GET', $history, $ownerToken)->assertOk()->assertJsonCount(0, 'data');
        $this->asToken('POST', $visit, $visitorToken)->assertNoContent();
        $this->asToken('POST', '/api/v1/profiles/'.$visitorProfile->public_id.'/block', $ownerToken)->assertNoContent();
        $this->asToken('GET', $history, $ownerToken)->assertOk()->assertJsonCount(0, 'data');
        $this->asToken('PATCH', $history, $visitorToken, ['share_visits' => false])->assertNoContent();
        $this->assertDatabaseCount('profile_views', 0);
    }

    public function test_public_search_listings_require_opt_in_and_hide_full_profile_data(): void
    {
        $this->seed();
        $member = $this->member('public-consent@example.test');
        $profile = $this->profile($member, ['city' => 'Chennai']);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $listing = '/api/v1/search-listings/'.$profile->profile_code;
        $settings = '/api/v1/profile/me/search-listing';

        $this->getJson($listing, $this->brand())->assertNotFound();
        $this->getJson('/api/v1/search-listings', $this->brand())->assertExactJson(['profiles' => []]);
        $this->asToken('PATCH', $settings, $token, ['enabled' => true])->assertOk();
        $this->getJson($listing, $this->brand())->assertExactJson([
            'profile_code' => $profile->profile_code, 'city' => 'Chennai', 'online' => false,
        ]);
        $this->getJson('/api/v1/search-listings', $this->brand())->assertExactJson(['profiles' => [$profile->profile_code]]);
        $this->getJson($listing, ['X-Matrimony-Brand' => 'indianmatrimony'])->assertNotFound();
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/profiles/'.$profile->profile_code, $this->brand())->assertUnauthorized();
        $this->asToken('PATCH', $settings, $token, ['enabled' => false])->assertOk();
        $this->getJson($listing, $this->brand())->assertNotFound();
        $this->asToken('PATCH', $settings, $token, ['enabled' => true])->assertOk();
        $this->asToken('PATCH', '/api/v1/profile/me/visibility', $token, ['discoverable' => false])->assertOk();
        $this->getJson($listing, $this->brand())->assertNotFound();
        $this->getJson('/api/v1/search-listings', $this->brand())->assertExactJson(['profiles' => []]);
    }

    public function test_public_profile_shows_only_shared_details_and_respects_visibility(): void
    {
        $this->seed();
        $member = $this->member('preview-private@example.test');
        $profile = $this->profile($member, [
            'display_name' => 'Sample Preview', 'gender' => 'man', 'education' => 'B.Sc.',
            'occupation' => 'Engineer',
            'answers' => [2 => ['community' => 'agamudiyar'], 4 => ['family_summary' => 'close_knit, Private family address'], 5 => ['nakshatra' => 0, 'rasi' => 0]],
        ]);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $page = '/profile-preview/'.$profile->profile_code;
        $api = '/api/v1/profiles/preview/'.$profile->profile_code;

        $this->get('/')->assertOk()->assertSee($page);
        $this->get('/matrimony/chennai')->assertOk()->assertSee($page);
        $this->getJson($api, $this->brand())->assertExactJson([
            'name' => 'Sample Preview', 'profile_code' => $profile->profile_code, 'photo' => null,
            'education' => 'B.Sc.', 'occupation' => 'Engineer', 'gender' => 'Man',
        ]);
        $this->from('/profile/privacy')->withSession(['matrimony.member_token' => $token])
            ->post('/actions/public-details', ['enabled' => '1'])->assertRedirect('/profile/privacy');
        $this->flushSession();
        $this->get($page)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('Aswini')->assertSee('Mesham')
            ->assertSee('Close-knit family')->assertDontSee('Agamudayar')->assertDontSee('Private family address')->assertDontSee($member->email);
        $this->asToken('PATCH', '/api/v1/profile/me/public-details', $token, ['enabled' => true, 'share_community' => true])->assertOk();
        $this->get($page)->assertOk()->assertSee('Agamudayar');
        $this->getJson($api, $this->brand('indianmatrimony'))->assertNotFound();
        $this->asToken('GET', $api, $token)->assertNotFound();
        $this->asToken('PATCH', '/api/v1/profile/me/visibility', $token, ['discoverable' => false])->assertOk();
        $this->get($page)->assertNotFound();
        $this->assertFalse($profile->fresh()->public_details_enabled);
        $this->assertFalse($profile->fresh()->public_community_enabled);
    }

    public function test_porutham_uses_only_opted_in_visible_profiles_and_shows_ten_checks_in_admin(): void
    {
        $this->seed();
        $member = $this->member('porutham-member@example.test');
        $viewer = $this->profile($member, ['gender' => 'woman', 'answers' => [5 => ['birth_city' => 'Chennai']]]);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $settings = '/api/v1/profile/me/porutham';
        $feed = '/api/v1/matches?mode=porutham';
        $this->asToken('GET', $feed, $token)->assertExactJson(['ready' => false, 'data' => []]);
        $this->asToken('PATCH', $settings, $token, ['porutham_enabled' => true])->assertUnprocessable()
            ->assertJsonValidationErrors(['nakshatra', 'nakshatra_pada']);
        $this->asToken('PATCH', $settings, $token, ['porutham_enabled' => true, 'nakshatra' => 0, 'nakshatra_pada' => 1])
            ->assertOk()->assertJsonPath('answers.5.birth_city', 'Chennai');
        $chart = ['gender' => 'man', 'answers' => [5 => ['porutham_enabled' => true, 'nakshatra' => 17, 'nakshatra_pada' => 4]]];
        $candidate = $this->profile($this->member('porutham-visible@example.test'), $chart);
        $alternative = $this->profile($this->member('porutham-alternative@example.test'), $chart);
        $this->profile($this->member('porutham-hidden@example.test'), ['discoverable' => false] + $chart);
        $this->profile($this->member('porutham-other@example.test', 'indianmatrimony'), $chart);
        $this->profile($this->member('porutham-optout@example.test'), ['gender' => 'man']);

        config(['matrimony.porutham_ollama_model' => 'local-test']);
        Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"order":[2,1]}'])]);
        $response = $this->asToken('GET', $feed, $token)->assertOk()->assertJsonPath('ready', true)->assertJsonCount(2, 'data')
            ->assertJsonCount(10, 'data.0.porutham.checks')->assertJsonPath('data.0.porutham.checks.Rajju', 'no_match')
            ->assertJsonPath('data.0.porutham.checks.Vedha', 'no_match');
        $this->assertNotNull($response->json('ai_summary'));
        Http::assertSent(fn ($request) => ! str_contains($request->body(), $viewer->profile_code)
            && ! str_contains($request->body(), 'Chennai') && str_contains($request->body(), 'preference_fit'));
        $this->asToken('POST', '/api/v1/profiles/'.$candidate->public_id.'/block', $token)->assertNoContent();
        $this->asToken('GET', $feed, $token)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.profile.profile_code', $alternative->profile_code)->assertJsonPath('ai_summary', null);

        $staff = StaffUser::create(['brand_id' => $member->brand_id, 'name' => 'Porutham reviewer',
            'email' => 'porutham-reviewer@example.test', 'password' => self::PASSWORD]);
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        Livewire::test(PoruthamProfile::class, ['record' => $viewer->profile_code])->assertSee($alternative->profile_code)
            ->assertDontSee($candidate->profile_code)->assertSee('See all ten checks');
    }

    public function test_biodata_download_routes_require_a_member_or_staff_session(): void
    {
        $this->seed();
        $this->getJson('/api/v1/profile/me/biodata.pdf', $this->brand())->assertUnauthorized();
        $this->get('/admin/profile-directory/TN-MAT-43834018/biodata.pdf')->assertRedirect('/admin/login');
        $member = $this->member('empty-biodata@example.test');
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $this->asToken('GET', '/api/v1/profile/me/biodata.pdf', $token)->assertNotFound();
    }

    public function test_member_can_download_biodata_with_saved_birth_details(): void
    {
        $this->seed();
        $member = $this->member('download-biodata@example.test');
        $profile = $this->profile($member, ['answers' => [
            2 => ['sub_community' => 'Sample Sub Community'],
            5 => ['nakshatra' => 0, 'rasi' => 0, 'nakshatra_pada' => 1],
        ]]);
        $details = app(\App\Modules\Profile\Biodata::class)->details($profile)['personal'];
        $this->assertSame(['Sample Sub Community', 'Aswini', 'Mesham', '1st padham'], [
            $details['Sub Community'], $details['Star (Nakshatra)'], $details['Rasi'], $details['Padham'],
        ]);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $response = $this->asToken('GET', '/api/v1/profile/me/biodata.pdf', $token)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_members_can_save_biodata_during_onboarding_and_update_it_after_approval(): void
    {
        $this->seed();
        $member = $this->member('biodata@example.test');
        $profile = $this->profile($member, ['status' => 'draft', 'next_step' => 4]);
        $token = $member->createToken('member', ['member'])->plainTextToken;
        $details = [
            'father_name' => 'Sample Father', 'mother_name' => 'Sample Mother',
            'brothers' => "Sample Brother One\nSample Brother Two", 'sisters' => 'Sample Sister',
            'permanent_address' => '12 Example Road', 'residential_address' => '34 Sample Lane',
        ];
        $this->asToken('PATCH', '/api/v1/profile/me', $token, $details + ['step' => 4, 'diet' => 'vegan'])
            ->assertOk()->assertJsonPath('next_step', 5);
        $this->assertSame($details + ['diet' => 'vegan'], $profile->refresh()->answers[4]);
        $this->asToken('PATCH', '/api/v1/profile/me', $token, ['step' => 4, 'diet' => 'vegetarian'])
            ->assertOk()->assertJsonPath('answers.4.father_name', 'Sample Father');

        $profile->update(['status' => 'approved']);
        $this->asToken('PATCH', '/api/v1/profile/me/biodata', $token, ['residential_address' => str_repeat('a', 181)])
            ->assertUnprocessable()->assertJsonValidationErrors('residential_address');
        $this->asToken('PATCH', '/api/v1/profile/me/biodata', $token, ['residential_address' => null, 'sisters' => 'Two sisters'])
            ->assertOk()->assertJsonPath('answers.4.residential_address', null)->assertJsonPath('answers.4.sisters', 'Two sisters')
            ->assertJsonPath('answers.4.diet', 'vegetarian')->assertJsonPath('answers.4.permanent_address', '12 Example Road');
        $this->assertSame('approved', $profile->refresh()->status);
    }

    public function test_staff_moderation_is_brand_scoped_and_creates_an_audit_entry(): void
    {
        $this->seed();
        $user = $this->member('review@example.test');
        $profile = $this->profile($user, ['status' => 'pending', 'answers' => [
            2 => ['mother_tongue' => 'Tamil', 'community' => 'Sample community'],
            4 => ['family_summary' => 'Sample family background', 'father_name' => 'Sample Father',
                'mother_name' => 'Sample Mother', 'brothers' => "First Brother\nSecond Brother", 'sisters' => 'Sample Sister',
                'permanent_address' => "12 Example Road\nSample Town", 'residential_address' => '34 Sample Lane'],
            5 => ['birth_time' => '08:45'],
            7 => ['preferred_language' => ['Telugu', 'Malayalam']],
        ]]);
        $foreign = $this->profile($this->member('foreign@example.test', 'indianmatrimony'), ['status' => 'pending']);
        $staff = StaffUser::create(['brand_id' => $user->brand_id, 'name' => 'Test Moderator', 'email' => 'reviewer@example.test', 'password' => self::PASSWORD]);
        $this->get('/admin/profiles')->assertRedirect('/admin/login');
        $this->actingAs($staff, 'staff')->get('/admin/profiles')->assertRedirect();
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        Livewire::test(ReviewProfiles::class)->assertCanSeeTableRecords([$profile])
            ->assertSee('/admin/profile-directory/'.$profile->profile_code);
        Livewire::test(ViewProfile::class, ['record' => $foreign->profile_code])->assertStatus(404);
        Livewire::test(PrintProfile::class, ['record' => $foreign->profile_code])->assertStatus(404);
        Livewire::test(ViewProfile::class, ['record' => $profile->profile_code])->assertSee('No photos shared with members.');
        Storage::fake('local');
        foreach (['members' => 'pending', 'owner' => 'private'] as $visibility => $status) {
            $path = $visibility.'.jpg';
            Storage::disk('local')->put($path, $visibility.'-photo-fixture');
            Photo::create(['public_id' => Str::ulid()->toString(), 'brand_id' => $user->brand_id, 'user_id' => $user->id,
                'path' => $path, 'visibility' => $visibility, 'status' => $status]);
        }
        Storage::disk('local')->put('portrait.jpg', 'approved-portrait-fixture');
        Photo::create(['public_id' => Str::ulid()->toString(), 'brand_id' => $user->brand_id, 'user_id' => $user->id,
            'path' => 'portrait.jpg', 'visibility' => 'members', 'status' => 'approved']);
        $review = Livewire::test(ViewProfile::class, ['record' => $profile->profile_code]);
        Livewire::test(PrintProfile::class, ['record' => $profile->profile_code])->assertSee('Print A4')
            ->assertSee($profile->profile_code)->assertSee('Sample family background')
            ->assertSee('Personal Details')->assertSee('Family Details')->assertSee('Contact Details')
            ->assertSee('Sample Father')->assertSee('Sample Mother')->assertSee('First Brother, Second Brother')
            ->assertSee('Sample Sister')->assertSee('12 Example Road, Sample Town')->assertSee('34 Sample Lane')
            ->assertSee('Profile portrait')->assertSee(base64_encode('approved-portrait-fixture'))
            ->assertDontSee(base64_encode('members-photo-fixture'))->assertDontSee(base64_encode('owner-photo-fixture'))
            ->assertDontSee('Mark reviewed');
        $review->assertSee('Sample community')->assertSee('Sample family background')->assertSee('08:45')
            ->assertSee('Telugu')->assertSee('Malayalam')->assertSee('Awaiting photo review')
            ->assertSee(base64_encode('members-photo-fixture'))->assertDontSee(base64_encode('owner-photo-fixture'))
            ->assertActionHidden('approved')
            ->callAction('review')->assertHasNoActionErrors()
            ->assertActionVisible('approved')->callAction('approved')->assertHasNoActionErrors();
        $this->assertSame('approved', $profile->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['staff_user_id' => $staff->id, 'subject_public_id' => $profile->public_id, 'action' => 'profile.approved']);
        $this->expectException(ModelNotFoundException::class);
        app(Moderation::class)->decide($staff, $foreign->id, 'approved');
    }

    public function test_brand_admin_can_edit_suspend_block_and_restore_a_deleted_profile(): void
    {
        $this->seed();
        $user = $this->member('managed@example.test');
        $profile = $this->profile($user, ['status' => 'pending']);
        $token = $user->createToken('member', ['member'])->plainTextToken;
        $staff = StaffUser::create([
            'brand_id' => $user->brand_id, 'name' => 'Brand Admin', 'email' => 'directory-admin@example.test',
            'password' => self::PASSWORD, 'role' => 'brand_admin',
        ]);
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        app(Moderation::class)->review($staff, $profile->id);

        $directory = Livewire::test(ListProfiles::class)->assertCanSeeTableRecords([$profile]);
        Livewire::test(EditProfile::class, ['record' => $profile->profile_code])
            ->fillForm([
                'display_name' => 'Updated name', 'city' => 'Madurai', 'education' => 'B.Sc.', 'occupation' => 'Engineer',
            ])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Madurai', $profile->refresh()->city);
        $this->assertNull($profile->reviewed_at);

        foreach (['suspended', 'restore_suspended', 'blocked', 'deleted', 'restore_deleted', 'restore_blocked'] as $action) {
            $directory->callAction(TestAction::make($action)->table($profile))->assertHasNoActionErrors();
            if ($action === 'blocked') {
                $this->assertSame('blocked', $profile->refresh()->status);
                $this->assertSame(0, $user->tokens()->count());
                $this->asToken('GET', '/api/v1/profile/me', $token)->assertUnauthorized();
                $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD], $this->brand())
                    ->assertJsonValidationErrors('email');
                $this->actingAs($staff, 'staff');
            }
            if ($action === 'deleted') {
                $this->assertSame('deleted', $profile->refresh()->status);
            }
        }
        $this->assertSame('pending', $profile->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['subject_public_id' => $profile->public_id, 'action' => 'profile.deleted']);
    }

    public function test_matches_use_available_preferences_without_revealing_private_data(): void
    {
        $this->seed();
        $viewer = $this->member('viewer@example.test');
        $this->profile($viewer, [
            'answers' => [4 => ['interests' => 'music, hiking'], 7 => ['preferred_city' => 'Madurai', 'preferred_language' => 'Tamil']],
        ]);
        $match = $this->profile($this->member('match@example.test'), [
            'city' => 'Madurai',
            'answers' => [2 => ['mother_tongue' => 'Tamil', 'community' => 'Private value'], 4 => ['interests' => 'music, hiking'], 7 => ['preferred_city' => 'Chennai']],
        ]);
        $partial = $this->profile($this->member('partial@example.test'), [
            'city' => 'Madurai',
            'answers' => [7 => ['preferred_city' => 'Chennai']],
        ]);
        $this->profile($this->member('hidden@example.test'), ['discoverable' => false, 'city' => 'Madurai']);
        $token = $viewer->createToken('member', ['member'])->plainTextToken;

        $this->asToken('GET', '/api/v1/matches/daily', $token)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.profile.id', $match->public_id)->assertJsonPath('data.0.match.coverage', 60)
            ->assertJsonPath('data.0.match.mutual', true)
            ->assertJsonPath('data.1.profile.id', $partial->public_id)->assertJsonPath('data.1.match.coverage', 45)
            ->assertJsonPath('data.1.match.mutual', false)->assertDontSee('Private value');
        $this->asToken('GET', '/api/v1/matches?mode=mutual', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->asToken('POST', '/api/v1/profiles/'.$match->public_id.'/block', $token)->assertNoContent();
        $this->asToken('GET', '/api/v1/matches?mode=mutual', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_matches_use_any_selected_option_and_the_opposite_profile_gender(): void
    {
        $this->seed();
        $viewer = $this->member('multi-viewer@example.test');
        $viewerProfile = $this->profile($viewer, ['gender' => 'man']);
        $peer = $this->member('multi-peer@example.test');
        $details = [
            'city' => 'Madurai', 'education' => 'B.Sc.', 'occupation' => 'Engineer',
            'answers' => [2 => ['mother_tongue' => 'Tamil'], 4 => ['diet' => 'vegan'], 7 => ['preferred_city' => 'Chennai']],
        ];
        $match = $this->profile($peer, ['gender' => 'woman'] + $details);
        $this->profile($this->member('same-gender@example.test'), ['gender' => 'man'] + $details);
        $token = $viewer->createToken('member', ['member'])->plainTextToken;
        $preferences = [
            'preferred_city' => ['Chennai', 'madurai'],
            'preferred_education' => ['MBA', 'B.Sc.'],
            'preferred_occupation' => ['Designer', 'Engineer'],
            'preferred_language' => ['English', 'Tamil'],
            'preferred_diet' => ['vegetarian', 'vegan'],
        ];

        $this->asToken('PATCH', '/api/v1/profile/me/preferences', $token, ['preferred_diet' => ['invalid']])
            ->assertJsonValidationErrors('preferred_diet.0');
        $this->asToken('PATCH', '/api/v1/profile/me/preferences', $token, $preferences)
            ->assertOk()->assertJsonPath('answers.7.preferred_city', $preferences['preferred_city']);
        $this->asToken('GET', '/api/v1/matches/daily', $token)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.profile.id', $match->public_id);
        $this->asToken('GET', '/api/v1/matches?mode=mutual', $token)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.profile.id', $match->public_id)->assertJsonPath('data.0.match.coverage', 80)
            ->assertJsonPath('data.0.match.score', 100);
        $this->asToken('GET', '/api/v1/matches?mode=mutual', $peer->createToken('member', ['member'])->plainTextToken)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.profile.id', $viewerProfile->public_id);
        $this->asToken('PATCH', '/api/v1/profile/me/preferences', $token, ['preferred_city' => []])
            ->assertOk()->assertJsonPath('answers.7.preferred_city', []);
    }

    public function test_public_boost_catalog_uses_independent_prices_and_exact_durations(): void
    {
        $this->seed();
        $response = $this->getJson('/api/v1/boost-packages', $this->brand())->assertOk()->assertJsonPath('currency', 'INR');
        $this->assertSame([9900, 24900, 49900, 149900], array_column($response->json('packages'), 'amount_minor'));
        $this->assertSame([24, 72, 168, 720], array_column($response->json('packages'), 'duration_hours'));
    }

    private function member(string $email, string $brand = 'tamizhan'): User
    {
        return User::create([
            'brand_id' => Brand::where('slug', $brand)->sole()->id,
            'email' => $email, 'password' => self::PASSWORD, 'email_verified_at' => now(),
        ]);
    }

    private function profile(User $user, array $attributes = []): Profile
    {
        return $user->profile()->create($attributes + [
            'brand_id' => $user->brand_id, 'public_id' => Str::ulid()->toString(), 'status' => 'approved',
            'answers' => [], 'display_name' => 'Sample', 'date_of_birth' => '1995-01-01',
            'city' => 'Chennai', 'discoverable' => true,
        ]);
    }

    private function brand(string $slug = 'tamizhan'): array
    {
        return ['X-Matrimony-Brand' => $slug];
    }

    private function asToken(string $method, string $path, string $token, array $data = [], string $brand = 'tamizhan'): TestResponse
    {
        app('auth')->forgetGuards();

        return $this->json($method, $path, $data, $this->brand($brand) + ['Authorization' => 'Bearer '.$token]);
    }
}
