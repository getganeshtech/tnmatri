<?php

namespace Tests\Feature;

use App\Modules\Brand\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmailSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscriptions_are_validated_and_deduplicated_by_brand(): void
    {
        $this->seed();
        $url = '/api/v1/email-subscriptions';
        $headers = ['X-Matrimony-Brand' => 'tamizhan'];
        $email = 'updates@example.test';

        $this->postJson($url, ['email' => 'invalid'], $headers)->assertJsonValidationErrors('email');
        $this->postJson($url, ['email' => strtoupper($email)], $headers)->assertNoContent();
        $this->postJson($url, ['email' => $email], $headers)->assertNoContent();
        $this->assertDatabaseCount('email_subscriptions', 1);
        $this->assertDatabaseHas('email_subscriptions', ['email' => $email, 'brand_id' => Brand::where('slug', 'tamizhan')->value('id')]);

        $this->postJson($url, ['email' => $email], ['X-Matrimony-Brand' => 'indianmatrimony'])->assertNoContent();
        $this->assertSame(2, DB::table('email_subscriptions')->where('email', $email)->distinct()->count('brand_id'));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('otp_requests', 0);
    }
}
