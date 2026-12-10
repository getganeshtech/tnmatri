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

    public function test_member_pages_require_a_member_session(): void
    {
        $this->get('/dashboard')->assertRedirect('/login?next=%2Fdashboard');
        $this->get('/visitors')->assertRedirect('/login?next=%2Fvisitors');
        $this->get('/register/password')->assertRedirect('/register');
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
            ->assertSee('Profile status')
            ->assertSee('Continue profile setup');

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
