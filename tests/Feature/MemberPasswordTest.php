<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Notification\SendSiteEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MemberPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_is_brand_scoped_and_single_use_and_revokes_old_sessions(): void
    {
        Queue::fake();
        $this->seed();
        $account = User::create([
            'brand_id' => Brand::where('slug', 'tamizhan')->firstOrFail()->id,
            'email' => 'reset-member@example.test', 'password' => 'Before-reset-123', 'email_verified_at' => now(),
        ]);
        $account->createToken('old session');

        $this->post('/forgot-password', ['email' => $account->email])->assertSessionHas('success');
        $job = Queue::pushed(SendSiteEmail::class)->sole();
        $this->get($job->url)->assertOk()->assertSee('Choose a new password');
        $data = ['password' => 'After-reset-456', 'password_confirmation' => 'After-reset-456'];
        $this->post($job->url, $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check($data['password'], $account->fresh()->password));
        $this->assertSame(0, $account->tokens()->count());
        $this->get($job->url)->assertForbidden();
        Queue::assertPushed(SendSiteEmail::class, fn ($mail) => $mail->subject === 'Your password was changed');

        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertSessionHas('success');
        Queue::assertPushed(SendSiteEmail::class, 2);
    }
}
