<?php

namespace Tests\Feature;

use App\Filament\Resources\ManualPaymentRequestResource\Pages\ListManualPaymentRequests;
use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Payment\ManualPaymentRequests;
use App\Modules\Payment\OfflineReview;
use App\Modules\Payment\Order;
use App\Modules\Subscription\Entitlements;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommercialTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_boost_stays_pending_until_finance_records_payment_and_activates_it(): void
    {
        $this->seed();
        [$member] = $this->member('boost-buyer');
        $finance = $this->staff('boost-finance', 'finance');
        $payload = ['product' => 'instant'];
        for ($read = 0; $read < 12; $read++) {
            $this->requestAs($member, 'GET', '/orders')->assertOk();
        }
        $request = $this->requestAs($member, 'POST', '/orders/manual-boost', $payload)
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('amount_minor', 9900)->json('public_id');
        $this->requestAs($member, 'POST', '/orders/manual-boost', $payload)->assertOk()->assertJsonPath('public_id', $request);
        for ($retry = 0; $retry < 8; $retry++) {
            $this->requestAs($member, 'POST', '/orders/manual-boost', $payload)->assertOk()->assertJsonPath('public_id', $request);
        }
        $this->requestAs($member, 'POST', '/orders/manual-boost', $payload)->assertTooManyRequests();
        $this->requestAs($member, 'GET', '/orders')->assertOk()->assertJsonCount(1, 'orders');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('boost_orders', 0);

        $order = Order::where('public_id', $request)->sole();
        $details = ['reference' => 'Offline-283', 'payment_mode' => 'upi', 'transaction_number' => 'TXN-19283',
            'transaction_date' => now('Asia/Kolkata')->toDateString()];
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($finance, 'staff');
        Livewire::test(ListManualPaymentRequests::class)->assertCanSeeTableRecords([$order])
            ->assertSee($order->user->profile->profile_code)->assertSee('Awaiting verification')
            ->callAction(TestAction::make('activate')->table($order), data: $details)->assertHasNoActionErrors()
            ->assertSee('Active');
        $this->assertSame('paid', $order->fresh()->status);
        $payment = DB::table('payments')->where('order_id', $order->id)->first();
        $this->assertSame('Offline-283', Crypt::decryptString($payment->reference));
        $this->assertSame('TXN-19283', Crypt::decryptString($payment->transaction_number));
        $this->assertSame('upi', $payment->payment_mode);
        $this->assertSame($details['transaction_date'], $payment->transaction_date);
        $boost = DB::table('boost_orders')->where('order_id', $order->id)->first();
        $this->assertSame($boost->ends_at, CarbonImmutable::parse($boost->starts_at)->addDay()->toDateTimeString());
        app(ManualPaymentRequests::class)->activate($finance, $order->id, $details, app(Entitlements::class));
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('boost_orders', 1);
        $this->requestAs($member, 'GET', '/boosts')->assertOk()->assertJsonPath('data.0.state', 'active');
    }

    public function test_manual_membership_starts_after_finance_verifies_offline_payment(): void
    {
        $this->seed();
        [$member] = $this->member('membership-buyer');
        $this->assertNull(config('matrimony.offline_transfer.tamizhan'));
        $user = User::where('email', 'membership-buyer@example.test')->sole();
        $user->profile()->update(['discoverable' => false]);
        $this->requestAs($member, 'POST', '/orders/manual-membership', ['product' => 'free'])->assertNotFound();
        $this->requestAs($member, 'POST', '/orders/manual-membership', ['product' => 'elite'])->assertNotFound();
        $payload = ['product' => 'gold'];
        $reference = $this->requestAs($member, 'POST', '/orders/manual-membership', $payload)
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('amount_minor', 199900)->json('public_id');
        $this->requestAs($member, 'POST', '/orders/manual-membership', $payload)->assertOk()->assertJsonPath('public_id', $reference);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('subscriptions', 0);

        $order = Order::where('public_id', $reference)->sole();
        $details = ['reference' => 'Offline-384', 'payment_mode' => 'bank_transfer', 'transaction_number' => 'TXN-32834',
            'transaction_date' => now('Asia/Kolkata')->toDateString()];
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($this->staff('membership-finance', 'finance'), 'staff');
        Livewire::test(ListManualPaymentRequests::class)->assertCanSeeTableRecords([$order])
            ->assertSee('Awaiting verification')->assertSee('Gold')
            ->callAction(TestAction::make('activate')->table($order), data: $details)->assertHasNoActionErrors();

        $this->requestAs($member, 'GET', '/orders')->assertOk()->assertJsonPath('membership.name', 'Gold')
            ->assertJsonPath('membership.contact_remaining', 75)->assertJsonPath('membership.boost_remaining', 3);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'payment_mode' => 'bank_transfer']);
        $this->assertDatabaseCount('boost_orders', 0);
    }

    public function test_manual_payment_is_never_credited_before_scoped_review_and_replays_grant_once(): void
    {
        $this->seed();
        config(['matrimony.offline_transfer.tamizhan' => 'Test fixture only']);
        [$member] = $this->member('member');
        [$other, $peer] = $this->member('other');
        $payload = $this->payment('membership', 'gold', ' TEST-19532018 ');
        $order = $this->submit($member, $payload);
        $this->assertSame(199900, $order->amount_minor);
        $this->requestAs($member, 'POST', '/orders/offline', $payload)->assertOk()->assertJsonPath('public_id', $order->public_id);
        $this->requestAs($other, 'POST', '/orders/offline', $this->payment('membership', 'silver', 'TEST19532018'))->assertConflict();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertStringNotContainsString('19532018', DB::table('payments')->value('reference'));

        $moderator = $this->staff('moderator', 'moderator');
        try {
            $this->review($moderator, $order, 'paid');
            $this->fail('A moderator cannot verify payments.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $foreignFinance = $this->staff('foreign', 'finance', 'indianmatrimony');
        try {
            $this->review($foreignFinance, $order, 'paid');
            $this->fail('A different brand cannot verify this order.');
        } catch (ModelNotFoundException) {
            $this->assertSame('pending', $order->refresh()->status);
        }
        $finance = $this->staff('finance', 'finance');
        $this->review($finance, $order, 'paid');
        $this->review($finance, $order, 'paid');
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->requestAs($member, 'GET', '/orders')->assertJsonPath('membership.contact_remaining', 75)
            ->assertJsonPath('membership.boost_remaining', 3);
        $this->requestAs($other, 'GET', '/orders')->assertJsonCount(0, 'orders');
        $this->grantMembership(User::where('email', 'other@example.test')->sole());
        $this->requestAs($member, 'POST', "/profiles/$peer/contact")->assertForbidden();
        $interest = $this->requestAs($member, 'POST', '/interests', ['profile_id' => $peer])->assertCreated()->json('id');
        $this->requestAs($other, 'PATCH', "/interests/$interest", ['decision' => 'accepted'])->assertOk();
        $this->requestAs($member, 'POST', "/profiles/$peer/contact")->assertForbidden();
        $this->requestAs($other, 'PATCH', '/profile/me/contact-sharing', ['share_email' => true])->assertOk();
        $this->requestAs($member, 'POST', "/profiles/$peer/contact")->assertOk()->assertJsonPath('email', 'other@example.test');
        $this->requestAs($member, 'POST', "/profiles/$peer/contact")->assertOk()->assertJsonPath('email', 'other@example.test');
        $this->requestAs($member, 'GET', '/orders')->assertJsonPath('membership.contact_remaining', 74);
        $this->requestAs($other, 'PATCH', '/profile/me/contact-sharing', ['share_email' => false])->assertOk();
        $this->requestAs($member, 'POST', "/profiles/$peer/contact")->assertForbidden();

        $included = ['client_id' => Str::uuid()->toString()];
        $boostId = $this->requestAs($member, 'POST', '/boosts/included', $included)->assertOk()->json('id');
        $this->requestAs($member, 'POST', '/boosts/included', $included)->assertOk()->assertJsonPath('id', $boostId);
        $this->requestAs($member, 'GET', '/boosts')->assertJsonPath('included_remaining', 2)->assertJsonCount(1, 'data');
        $rejected = $this->submit($member, $this->payment('membership', 'silver', 'TEST-REJECT-123'));
        $this->review($finance, $rejected, 'rejected');
        $this->assertDatabaseCount('subscriptions', 2);
    }

    public function test_independent_boosts_schedule_with_window_and_visibility_and_track_unique_funnel(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
        config(['matrimony.offline_transfer.tamizhan' => 'Test fixture only']);
        [$owner, $profile] = $this->member('spotlight');
        [$viewer, $viewerProfile] = $this->member('viewer');
        [$unmatched] = $this->member('unmatched');
        $this->requestAs($unmatched, 'PATCH', '/profile/me/preferences', ['preferred_city' => 'Mumbai'])->assertOk();
        $finance = $this->staff('finance', 'finance');
        $order = $this->submit($owner, $this->payment('boost', 'instant', 'TEST-BOOST-1001'));
        $this->review($finance, $order, 'paid');
        $this->assertDatabaseCount('subscriptions', 0);
        $this->grantMembership(User::where('email', 'viewer@example.test')->sole());
        $boost = $this->requestAs($owner, 'GET', '/boosts')->assertJsonPath('data.0.state', 'available')->json('data.0.id');
        $this->requestAs($viewer, 'POST', "/boosts/$boost/schedule")->assertNotFound();
        $this->requestAs($owner, 'POST', "/boosts/$boost/schedule", ['start_ist' => '2026-12-03T18:30'])
            ->assertOk()->assertJsonPath('state', 'scheduled')->assertJsonPath('starts_at', '2026-12-03T13:00:00+00:00');
        $this->requestAs($viewer, 'GET', '/profiles/search')->assertJsonMissingPath('featured');
        $this->requestAs($viewer, 'GET', '/boosts/profile-spotlight')->assertJsonPath('data', null);
        $this->travel(1)->hour();
        $this->requestAs($viewer, 'GET', '/boosts/profile-spotlight')->assertJsonPath('data.id', $profile);
        $this->requestAs($unmatched, 'GET', '/boosts/profile-spotlight')->assertJsonPath('data', null);
        $this->requestAs($viewer, 'GET', '/profiles/search')->assertJsonPath('featured.0.id', $profile);
        $this->requestAs($viewer, 'GET', '/profiles/search')->assertJsonPath('featured.0.id', $profile);
        $this->requestAs($unmatched, 'GET', '/profiles/search')->assertJsonMissingPath('featured');
        $this->requestAs($viewer, 'POST', "/profiles/$profile/featured-click")->assertNoContent();
        $this->requestAs($viewer, 'POST', "/profiles/$profile/featured-click")->assertNoContent();
        $this->requestAs($viewer, 'POST', '/interests', ['profile_id' => $profile])->assertCreated();
        $this->requestAs($owner, 'GET', '/boosts')->assertJsonPath('data.0.metrics', ['impressions' => 1, 'clicks' => 1, 'interests' => 1]);
        $this->requestAs($owner, 'POST', "/profiles/$viewerProfile/block")->assertNoContent();
        $this->requestAs($viewer, 'GET', '/profiles/search')->assertJsonMissingPath('featured');
        $this->requestAs($viewer, 'GET', '/boosts/profile-spotlight')->assertJsonPath('data', null);
        $this->travel(24)->hours();
        $this->requestAs($owner, 'GET', '/boosts')->assertJsonPath('data.0.state', 'expired');
    }

    public function test_profile_spotlight_rotates_only_active_purchased_boosts_for_approved_members(): void
    {
        $this->seed();
        config(['matrimony.offline_transfer.tamizhan' => 'Test fixture only']);
        [$viewer] = $this->member('spotlight-viewer');
        [$first, $firstId] = $this->member('spotlight-first');
        [$second, $secondId] = $this->member('spotlight-second');
        [$draft, $draftId] = $this->member('spotlight-draft');
        DB::table('profiles')->where('public_id', $draftId)->update(['status' => 'draft']);
        $finance = $this->staff('spotlight-finance', 'finance');
        foreach ([[$first, 'TEST-ROTATE-01'], [$second, 'TEST-ROTATE-02']] as [$owner, $reference]) {
            $order = $this->submit($owner, $this->payment('boost', 'instant', $reference));
            $this->review($finance, $order, 'paid');
            $boost = $this->requestAs($owner, 'GET', '/boosts')->json('data.0.id');
            $this->requestAs($owner, 'POST', "/boosts/$boost/schedule")->assertOk();
        }

        $url = '/boosts/profile-spotlight';
        $this->requestAs($draft, 'GET', $url)->assertForbidden();
        $ids = [$firstId, $secondId];
        sort($ids);
        $this->requestAs($viewer, 'GET', $url)->assertJsonPath('data.id', $ids[0]);
        $this->requestAs($viewer, 'GET', "$url?after={$ids[0]}")->assertJsonPath('data.id', $ids[1]);
        $this->requestAs($viewer, 'GET', "$url?after={$ids[1]}")->assertJsonPath('data.id', $ids[0]);
        $this->assertDatabaseCount('boost_impressions', 2);
        $this->travel(25)->hours();
        $this->requestAs($viewer, 'GET', "$url?after={$ids[1]}")->assertJsonPath('data', null);
    }

    private function submit(string $token, array $payload): Order
    {
        $id = $this->requestAs($token, 'POST', '/orders/offline', $payload)->assertCreated()->json('public_id');

        return Order::where('public_id', $id)->sole();
    }

    public function test_cashfree_requires_verified_amount_and_authentic_webhook_with_one_grant(): void
    {
        $this->seed();
        config(['matrimony.cashfree.tamizhan' => [
            'mode' => 'sandbox', 'id' => 'synthetic-id', 'secret' => 'synthetic-signature-key',
            'return' => 'https://web.example.test', 'notify' => 'https://api.example.test',
        ]]);
        $remoteAmount = 998;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$remoteAmount) {
            if ($request->method() === 'POST') {
                $this->assertSame(999, (int) $request['order_amount']);
                $this->assertTrue($request->hasHeader('x-idempotency-key'));
            }

            return Http::response([
                'order_id' => $request->method() === 'POST' ? $request['order_id'] : basename($request->url()),
                'order_amount' => $request->method() === 'POST' ? 999 : $remoteAmount,
                'order_currency' => 'INR', 'order_status' => $request->method() === 'POST' ? 'ACTIVE' : 'PAID',
                'cf_order_id' => 'provider-order-123', 'payment_session_id' => 'synthetic-session',
            ]);
        });

        [$member] = $this->member('online');
        [$outsider] = $this->member('outsider');
        $request = ['kind' => 'membership', 'product' => 'silver', 'client_id' => Str::uuid()->toString(), 'phone' => '9999999999'];
        $order = $this->requestAs($member, 'POST', '/orders/cashfree', $request)
            ->assertOk()->assertJsonPath('payment_session_id', 'synthetic-session')->json('id');
        $this->assertDatabaseCount('subscriptions', 0);
        $this->requestAs($outsider, 'POST', "/orders/cashfree/$order/confirm")->assertNotFound();
        $this->requestAs($member, 'POST', "/orders/cashfree/$order/confirm")->assertStatus(502);
        $this->assertDatabaseCount('subscriptions', 0);
        $remoteAmount = 999;

        $event = json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => [
            'order' => ['order_id' => $order], 'payment' => ['payment_status' => 'SUCCESS', 'cf_payment_id' => 'test-payment-1'],
        ]], JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->getTimestampMs();
        $validSignature = base64_encode(hash_hmac('sha256', $timestamp.$event, 'synthetic-signature-key', true));
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp];
        $webhook = '/api/v1/payments/cashfree/tamizhan';
        $this->call('POST', $webhook, [], [], [], $headers + ['HTTP_X_WEBHOOK_SIGNATURE' => 'invalid'], $event)->assertForbidden();
        $this->assertDatabaseCount('subscriptions', 0);
        $this->call('POST', $webhook, [], [], [], $headers + ['HTTP_X_WEBHOOK_SIGNATURE' => $validSignature], $event)->assertNoContent();
        $this->call('POST', $webhook, [], [], [], $headers + ['HTTP_X_WEBHOOK_SIGNATURE' => $validSignature], $event)->assertNoContent();
        $this->requestAs($member, 'POST', "/orders/cashfree/$order/confirm")->assertOk()->assertJsonPath('status', 'paid');
        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    private function review(StaffUser $staff, Order $order, string $decision): void
    {
        app(OfflineReview::class)->decide($staff, $order->id, $decision, app(Entitlements::class));
    }

    private function payment(string $kind, string $product, string $reference): array
    {
        return compact('kind', 'product', 'reference') + ['client_id' => Str::uuid()->toString()];
    }

    private function member(string $name): array
    {
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $user = User::create(['brand_id' => $brand->id, 'email' => $name.'@example.test', 'password' => 'synthetic-passphrase', 'email_verified_at' => now()]);
        $profile = $user->profile()->create([
            'brand_id' => $brand->id, 'public_id' => Str::ulid()->toString(), 'answers' => [],
            'status' => 'approved', 'discoverable' => true, 'display_name' => $name, 'city' => 'Chennai', 'date_of_birth' => '1995-01-01',
        ]);

        return [$user->createToken('member', ['member'])->plainTextToken, $profile->public_id];
    }

    private function staff(string $name, string $role, string $brand = 'tamizhan'): StaffUser
    {
        return StaffUser::create([
            'brand_id' => Brand::where('slug', $brand)->sole()->id,
            'email' => $name.'@staff.example.test', 'name' => $name, 'role' => $role, 'password' => 'synthetic-passphrase',
        ]);
    }

    private function requestAs(string $token, string $method, string $path, array $data = []): TestResponse
    {
        app('auth')->forgetGuards();

        return $this->json($method, '/api/v1'.$path, $data, ['X-Matrimony-Brand' => 'tamizhan', 'Authorization' => 'Bearer '.$token]);
    }
}
