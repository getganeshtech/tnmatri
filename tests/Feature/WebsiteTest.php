<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CMS\HeroBanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_verify_their_mobile_with_a_single_use_code(): void
    {
        $this->seed();
        $member = User::create([
            'brand_id' => Brand::where('slug', 'tamizhan')->sole()->id,
            'email' => 'mobile-verification@example.test',
            'password' => 'safe synthetic passphrase',
            'email_verified_at' => now(),
            'mobile' => '+919000000000',
        ]);
        $code = null;
        $this->mock(\App\Modules\Authentication\SmsVerification::class)
            ->shouldReceive('send')->once()->withArgs(function ($mobile, $otp, $challenge) use (&$code): bool {
                $code = $otp;

                return $mobile === '+919000000000' && strlen($otp) === 6 && filled($challenge);
            });

        $this->get('/verify-member-mobile')->assertRedirect('/login?next=%2Fverify-member-mobile');
        $this->withSession(['matrimony.member_token' => $member->createToken('member', ['member'])->plainTextToken]);
        $this->get('/verify-member-mobile')->assertOk()->assertSee('Request SMS code');
        $this->from('/verify-member-mobile')->post('/verify-member-mobile/send')->assertRedirect('/verify-member-mobile');
        $this->post('/verify-member-mobile/send')->assertRedirect('/verify-member-mobile');
        $this->post('/verify-member-mobile', ['code' => $code === '000000' ? '000001' : '000000'])->assertSessionHasErrors('code');
        $this->assertNull($member->fresh()->mobile_verified_at);
        $this->post('/verify-member-mobile', ['code' => $code])->assertRedirect('/verify-member-mobile');
        $this->assertNotNull($member->fresh()->mobile_verified_at);
        $this->post('/verify-member-mobile', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_landing_page_uses_the_laravel_api_and_existing_brand_content(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        HeroBanner::create([
            'brand_id' => $brand->id,
            'preset' => 'events',
            'title' => 'Plan a celebration that lasts a lifetime',
            'description' => 'Wedding venue quotes and event services from verified Tamil Nadu partners.',
            'position' => 1,
            'active' => true,
        ]);

        $response = $this->get('/')
            ->assertOk()
            ->assertSee('Find a life partner who feels right.')
            ->assertDontSee('Plan a celebration that lasts a lifetime')
            ->assertSee('Create your free profile')
            ->assertDontSee('This section is temporarily unavailable');

        $response->assertSee('class="city-map-svg"', false)
            ->assertSee('aria-label="Chennai matrimony"', false)
            ->assertSee('class="feature-strip"', false)
            ->assertSee('Meet members across Tamil Nadu')
            ->assertSee('class="preview-group preview-group-men"', false)
            ->assertSee('class="preview-group preview-group-women"', false)
            ->assertSee('href="/matrimony/tirunelveli"', false);
        $this->assertSame(6, substr_count($response->getContent(), 'class="city-pin"'));
        $this->assertSame(3, substr_count($response->getContent(), 'class="feature-icon"'));
        $this->assertSame(3, substr_count($response->getContent(), 'class="service-icon"'));
    }

    public function test_public_search_metadata_uses_the_configured_site_url(): void
    {
        config(['app.url' => 'https://tnmatri.com']);
        $this->seed();

        $home = $this->get('/?campaign=test')->assertOk()
            ->assertSee('<link rel="canonical" href="https://tnmatri.com/">', false);
        $document = new \DOMDocument();
        @$document->loadHTML($home->getContent());
        $scripts = (new \DOMXPath($document))->query('//script[@type="application/ld+json"]');
        $this->assertSame(1, $scripts->length);
        $schema = json_decode($scripts->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('WebSite', $schema['@type']);
        $this->assertSame('Tamizhan Matrimony', $schema['name']);
        $this->assertSame('https://tnmatri.com/', $schema['url']);
        $this->assertSame('Tamizhan Matrimony', $schema['publisher']['name']);

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: https://tnmatri.com/sitemap.xml');
        $sitemap = $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($sitemap->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('https://tnmatri.com/', (string) $xml->url[0]->loc);
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $this->assertContains('https://tnmatri.com/matrimony/chennai', array_map('strval', $xml->xpath('//s:loc')));
        foreach ($xml->url as $entry) {
            $url = (string) $entry->loc;
            $this->get(parse_url($url, PHP_URL_PATH))->assertOk()
                ->assertSee('<link rel="canonical" href="'.$url.'">', false);
        }
    }

    public function test_member_pages_require_a_member_session(): void
    {
        $this->get('/dashboard')->assertRedirect('/login?next=%2Fdashboard');
        $this->get('/visitors')->assertRedirect('/login?next=%2Fvisitors');
        $this->get('/register/password')->assertRedirect('/register');
    }

    public function test_city_map_uses_approved_discoverable_profiles_and_links_to_city_results(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        foreach ([
            ['Tiruppur', 'approved', true],
            ['Erode', 'draft', true],
            ['Vellore', 'approved', false],
            ['Mumbai', 'approved', true],
            ['கன்னியாகுமரி', 'approved', true],
        ] as $index => [$city, $status, $discoverable]) {
            $member = User::create(['brand_id' => $brand->id, 'email' => 'city-'.$index.'@example.test', 'password' => 'safe synthetic passphrase']);
            $member->profile()->create([
                'brand_id' => $brand->id, 'public_id' => Str::ulid()->toString(),
                'status' => $status, 'discoverable' => $discoverable, 'answers' => [],
                'display_name' => 'City Preview '.$index, 'gender' => 'man',
                'date_of_birth' => '1995-01-01', 'city' => $city,
            ]);
        }

        $this->get('/')->assertOk()
            ->assertSee('aria-label="Tiruppur matrimony"', false)
            ->assertDontSee('aria-label="Erode matrimony"', false)
            ->assertDontSee('aria-label="Vellore matrimony"', false)
            ->assertDontSee('aria-label="Mumbai matrimony"', false)
            ->assertSee('aria-label="Matrimony in more cities"', false)
            ->assertSee('href="/matrimony/mumbai"', false);
        $this->get('/matrimony/tiruppur')->assertOk()->assertSee('City Preview 0')->assertDontSee('City Preview 3')
            ->assertSee('class="candidate candidate-home"', false)->assertSee('Education Qualification:')
            ->assertSee('Sign in to Connect')->assertDontSee('/actions/interest');
        $this->get('/matrimony/by-city?name='.rawurlencode('கன்னியாகுமரி'))->assertOk()->assertSee('City Preview 4');
    }

    public function test_signed_in_dashboard_reuses_the_authenticated_api(): void
    {
        $this->seed();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $member = User::create([
            'brand_id' => $brand->id,
            'email' => 'website-member@example.test',
            'password' => 'safe synthetic passphrase',
            'email_verified_at' => now(),
        ]);
        $member->profile()->create([
            'brand_id' => $brand->id,
            'public_id' => Str::ulid()->toString(),
            'status' => 'draft',
            'answers' => [],
            'display_name' => 'Website Member',
            'date_of_birth' => '1995-01-01',
            'city' => 'Chennai',
        ]);
        $token = $member->createToken('member', ['member'])->plainTextToken;

        $this->withSession(['matrimony.member_token' => $token])
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeText('Website Member')
            ->assertSeeText('Welcome,')
            ->assertSee('Profile status')
            ->assertSee('Visitors')
            ->assertSee('Interests received')
            ->assertDontSee('Verified by profile review')
            ->assertSee('Continue profile setup')
            ->assertSeeText('IST')
            ->assertSee('/support?channel=phone#support-ticket')
            ->assertSee('/support#support-conversations')
            ->assertSee('/support#support-ticket');

        $this->get('/support?channel=phone')->assertOk()
            ->assertSeeText('Request a callback')
            ->assertSee('value="Phone support request"', false)
            ->assertSee('id="support-conversations"', false);

        $this->withSession(['matrimony.member_token' => $token])
            ->get('/profile')
            ->assertOk()
            ->assertSee('Personal details')
            ->assertSee('Date of birth');

        $this->from('/profile')
            ->withSession(['matrimony.member_token' => $token])
            ->post('/actions/profile-step', [
                'step' => 1,
                'display_name' => 'Updated Member',
                'date_of_birth' => '1995-01-01',
                'gender' => 'woman',
            ])
            ->assertRedirect('/profile?step=2')
            ->assertSessionHas('success');

        $this->assertSame('Updated Member', $member->profile()->firstOrFail()->answers[1]['display_name']);
        $member->profile()->update(['status' => 'approved']);
        $this->get('/dashboard')->assertOk()->assertSee('aria-label="Verified by profile review"', false);
    }

    public function test_membership_cards_show_plan_duration_in_days(): void
    {
        $this->seed();
        $response = $this->get('/plans')->assertOk()->assertDontSee('Duration Hours');
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);

        foreach (['free' => 'No expiry', 'silver' => '90', 'gold' => '180', 'platinum' => '365', 'elite' => '180'] as $plan => $days) {
            $this->assertSame($days, $xpath->evaluate(
                "normalize-space(//article[@data-plan='$plan']//dt[.='No. of Days']/following-sibling::dd[1])"
            ));
        }
    }

    public function test_public_pages_render_with_the_laravel_api(): void
    {
        $this->seed();

        $this->get('/matrimony/chennai')
            ->assertOk()
            ->assertSee('Meet Tamil matrimony profiles in Chennai');

        foreach (['/plans', '/boosts', '/search-listings', '/matrimony/chennai', '/faq', '/safety', '/events', '/events/quote', '/terms', '/privacy-policy'] as $path) {
            $this->get($path)->assertOk();
        }
    }
}
