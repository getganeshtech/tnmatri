<?php

namespace Tests\Feature;

use App\Filament\Resources\ManualPaymentRequestResource\Pages\ListManualPaymentRequests;
use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Notification\SendSiteEmail;
use App\Modules\Notification\SiteEmails;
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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommercialTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_profile_pages_show_membership_and_purchase_history(): void
    {
        $this->seed();
        [, $profileId] = $this->member('membership-report');
        $profile = \App\Modules\Profile\Profile::where('public_id', $profileId)->sole();
        $profile->update(['status' => 'pending']);
        $profile->user->update(['email_verified_at' => null, 'mobile_verified_at' => null, 'mobile' => '+919000000000']);
        $order = Order::create(app(\App\Modules\Payment\OrderCatalog::class)->snapshot('membership', 'silver', $profile->brand_id) + [
            'public_id' => (string) Str::ulid(), 'brand_id' => $profile->brand_id, 'user_id' => $profile->user_id,
            'client_id' => (string) Str::uuid(), 'method' => 'offline', 'status' => 'paid', 'paid_at' => now(),
        ]);
        app(Entitlements::class)->grant($order);
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($this->staff('profile-finances', 'brand_admin'), 'staff');

        $review = Livewire::test(\App\Filament\Resources\ProfileResource\Pages\ReviewProfiles::class)
            ->assertCanSeeTableRecords([$profile])->assertSee('Silver')->assertSee('Active')->assertSee('Expiry (IST)');
        $this->assertSame(\Filament\Tables\Enums\RecordActionsPosition::AfterCells, $review->instance()->getTable()->getRecordActionsPosition());
        Livewire::test(\App\Filament\Resources\ProfileDirectoryResource\Pages\ViewProfile::class, ['record' => $profile->profile_code])
            ->assertSee('Purchase History')->assertSee($order->requestNumber())->assertSee('INR 999.00')->assertSee('Active')
            ->assertSee('Not verified')->assertSee('Send SMS Code')->assertSee('Send Verification Email');
        $expires = DB::table('subscriptions')->where('order_id', $order->id)->value('ends_at');
        Livewire::test(\App\Filament\Resources\SalesReportResource\Pages\ListSales::class)
            ->assertSee('Expiry Date &amp; Time (IST)', false)
            ->assertTableColumnStateSet('package_expiry', CarbonImmutable::parse($expires)->toDateTimeString(), record: $order)
            ->sortTable('package_expiry')->assertCanSeeTableRecords([$order])
            ->callAction(TestAction::make('export')->table())->assertFileDownloaded('sales-report.xlsx');
        $this->travel(91)->days();
        Livewire::test(\App\Filament\Resources\ProfileResource\Pages\ReviewProfiles::class)->assertSee('Silver')->assertSee('Expired');
    }

    public function test_astrology_payment_creates_a_private_request_without_a_membership(): void
    {
        $this->seed();
        config(['matrimony.phonepe_qr_enabled' => true]);
        \Illuminate\Support\Facades\Storage::fake('local');
        [$token] = $this->member('astrology-buyer');
        Brand::where('slug', 'tamizhan')->update(['astrology_fee_minor' => 9900]);
        $this->withSession(['matrimony.member_token' => $token])->get('/astrology')->assertOk()->assertSee('Date of birth');
        $this->get('/profile?edit=1&step=5')->assertOk()->assertSee('Star (Nakshatra)')->assertSee('Revathi');
        $payload = $this->payment('astrology', 'birth-chart', 'ASTRO-123456') + [
            'upi_app' => 'gpay', 'transaction_date' => now('Asia/Kolkata')->toDateString(),
            'birth_date' => '1993-02-02', 'birth_time' => '09:30', 'birth_place' => 'Chennai, India',
            'receipt' => new \Illuminate\Http\UploadedFile(public_path('payments/tamizhan-upi.png'), 'receipt.png', 'image/png', null, true),
        ];
        $this->post('/actions/upi-receipt', $payload, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('amount_minor', 9900);
        $item = \App\Modules\Matchmaking\AstrologyRequest::with('order')->sole();
        $this->assertStringNotContainsString('Chennai', $item->getRawOriginal('birth_details'));
        $finance = $this->staff('astrology-finance', 'finance');
        app(OfflineReview::class)->decide($finance, $item->order_id, 'paid', app(Entitlements::class));
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_admin_can_manage_membership_duration_in_days(): void
    {
        $this->seed();
        $staff = $this->staff('membership-admin', 'brand_admin');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');

        $page = Livewire::test(\App\Filament\Pages\PlanPackage::class)
            ->assertSee('No. of days')->assertSee('No expiry')->assertDontSee('4320 hours');
        $page->callAction('add', ['name' => 'Trial plan', 'slug' => 'trial', 'price' => 49,
            'duration_days' => 15, 'contact_credits' => 0, 'boost_credits' => 0, 'available' => true])
            ->assertHasNoActionErrors();
        $catalog = app(\App\Modules\Payment\OrderCatalog::class);
        $this->assertSame(360, $catalog->snapshot('membership', 'trial', $staff->brand_id)['duration_hours']);

        $edit = TestAction::make('edit')->table('gold');
        $page->mountAction($edit)->assertSet('mountedActions.0.data.duration_days', 180)
            ->set('mountedActions.0.data.duration_days', 45)->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(1080, $catalog->snapshot('membership', 'gold', $staff->brand_id)['duration_hours']);
    }

    public function test_admin_can_add_a_booster_to_the_brand_catalog(): void
    {
        $this->seed();
        $staff = $this->staff('catalog-admin', 'brand_admin');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');
        Livewire::test(\App\Filament\Pages\BoosterPackage::class)->assertSee('Instant Boost')
            ->callAction('add', ['name' => 'Weekend package', 'slug' => 'weekend', 'price' => '149',
                'duration_hours' => 48, 'description' => 'Weekend placement', 'available' => true])
            ->assertHasNoActionErrors()->searchTable('Weekend')->assertSee('Weekend package')->assertDontSee('Instant Boost');

        $catalog = app(\App\Modules\Payment\OrderCatalog::class);
        $this->assertSame(14900, $catalog->snapshot('boost', 'weekend', $staff->brand_id)['amount_minor']);
        $other = Brand::where('slug', 'indianmatrimony')->sole();
        $this->assertNotContains('weekend', array_column(\App\Modules\Boost\BoostCatalog::packages($other->id), 'slug'));

        Livewire::test(\App\Filament\Pages\BoosterPackage::class)
            ->callAction(TestAction::make('edit')->table('instant'), ['name' => 'Instant Plus', 'price' => 125, 'duration_hours' => 24, 'description' => 'Day placement', 'available' => true])
            ->assertHasNoActionErrors()->assertSee('Instant Plus');
        $this->assertSame(12500, $catalog->snapshot('boost', 'instant', $staff->brand_id)['amount_minor']);
        $this->assertSame(9900, $catalog->snapshot('boost', 'instant', $other->id)['amount_minor']);
        Livewire::test(\App\Filament\Pages\BoosterPackage::class)
            ->callAction(TestAction::make('delete')->table('instant'))->assertHasNoActionErrors()->assertDontSee('Instant Plus');
        $this->assertNotContains('instant', array_column(\App\Modules\Boost\BoostCatalog::packages($staff->brand_id), 'slug'));
    }

    public function test_all_members_can_filter_and_export_accounts_without_profiles(): void
    {
        $this->seed();
        $this->member('directory-profile');
        $staff = $this->staff('directory-admin', 'brand_admin');
        $account = User::create(['brand_id' => $staff->brand_id, 'email' => 'no-profile@example.test', 'password' => 'test-password-123']);
        $other = User::create(['brand_id' => Brand::where('slug', 'indianmatrimony')->sole()->id, 'email' => 'other-brand@example.test', 'password' => 'test-password-123']);
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');
        Livewire::test(\App\Filament\Resources\MemberDirectoryResource\Pages\ListMembers::class)
            ->filterTable('status', 'none')->assertCanSeeTableRecords([$account])
            ->assertCanNotSeeTableRecords([$other, User::where('email', 'directory-profile@example.test')->sole()])
            ->callAction(TestAction::make('export')->table())->assertFileDownloaded('member-directory.xlsx');
    }

    public function test_package_upi_checkout_keeps_receipt_private_and_pending(): void
    {
        $this->seed();
        config(['matrimony.phonepe_qr_enabled' => true]);
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        [$token] = $this->member('upi-buyer');

        $this->withSession(['matrimony.member_token' => $token])->get('/payment/upi/boost/instant')
            ->assertOk()->assertSee('Instant Boost')->assertSee('Payment screenshot');

        $payload = $this->payment('boost', 'instant', 'UPI-123456') + [
            'upi_app' => 'phonepe', 'transaction_date' => now('Asia/Kolkata')->toDateString(),
            'receipt' => new \Illuminate\Http\UploadedFile(public_path('payments/tamizhan-upi.png'), 'receipt.png', 'image/png', null, true),
        ];
        $headers = ['X-Matrimony-Brand' => 'tamizhan', 'Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $this->post('/actions/upi-receipt', $payload, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'pending');
        $this->post('/api/v1/orders/upi', $payload, $headers)->assertOk();
        $payment = DB::table('payments')->sole();
        $this->assertSame('phonepe', $payment->upi_app);
        $disk->assertExists($payment->receipt_path);
        $this->assertCount(1, $disk->files('payment-receipts'));
        $this->assertDatabaseCount('boost_orders', 0);
        Filament::setCurrentPanel(Filament::getPanel('moderation'));
        $this->actingAs($this->staff('upi-finance', 'finance'), 'staff');
        $order = Order::findOrFail($payment->order_id);
        $finance = auth('staff')->user();
        Livewire::test(ListManualPaymentRequests::class)->assertCanSeeTableRecords([$order])
            ->assertSee('PhonePe')->assertSee($order->requestNumber())->searchTable($order->requestNumber())->assertCanSeeTableRecords([$order]);
        $admin = $this->staff('ledger-admin', 'brand_admin');
        $this->actingAs($admin, 'staff');
        $ledger = Livewire::test(\App\Filament\Resources\OrderLedgerResource\Pages\ListOrders::class)
            ->assertSee('Awaiting verification')->assertSee('Verify &amp; activate', false);
        $action = TestAction::make('paid')->table($order);
        $ledger->callAction($action, data: ['verified' => false, 'start_boost' => true])->assertHasActionErrors();
        $this->assertSame('pending', $order->fresh()->status);
        Livewire::test(\App\Filament\Resources\OrderLedgerResource\Pages\ListOrders::class)
            ->callAction($action, data: ['verified' => true, 'start_boost' => true])->assertHasNoActionErrors();
        $this->assertSame('paid', $order->fresh()->status);
        app(OfflineReview::class)->decide($finance, $order->id, 'paid', app(Entitlements::class), true);
        $this->assertNotNull(DB::table('boost_orders')->where('order_id', $order->id)->value('starts_at'));
        $invoice = \App\Modules\Payment\Invoice::where('order_id', $order->id)->sole();
        $this->assertStringStartsWith('%PDF-', $invoice->pdf());
        Livewire::test(\App\Filament\Resources\InvoiceResource\Pages\ListInvoices::class)
            ->assertCanSeeTableRecords([$invoice])->callAction(TestAction::make('export')->table())->assertFileDownloaded('verified-revenue.xlsx');
        Livewire::test(\App\Filament\Resources\SalesReportResource\Pages\ListSales::class)
            ->assertSee('Profile name')->assertSee('upi-buyer')->searchTable('missing profile')->assertCanNotSeeTableRecords([$order])
            ->searchTable('upi-buyer')->assertCanSeeTableRecords([$order])->filterTable('kind', 'membership')->assertCanNotSeeTableRecords([$order])
            ->filterTable('kind', 'boost')->assertCanSeeTableRecords([$order])
            ->callAction(TestAction::make('export')->table())->assertFileDownloaded('sales-report.xlsx');
    }

    public function test_member_directory_workbook_contains_membership_and_preserves_payment_reference_as_text(): void
    {
        $this->seed();
        [, $profileId] = $this->member('workbook-member');
        $profile = \App\Modules\Profile\Profile::where('public_id', $profileId)->sole();
        $profile->update(['answers' => [4 => ['father_name' => 'Sample Parent', 'sisters' => 'two'], 5 => ['rasi' => 0, 'nakshatra' => 0]]]);
        $order = Order::create(app(\App\Modules\Payment\OrderCatalog::class)->snapshot('membership', 'silver', $profile->brand_id) + [
            'public_id' => (string) Str::ulid(), 'brand_id' => $profile->brand_id, 'user_id' => $profile->user_id,
            'client_id' => (string) Str::uuid(), 'method' => 'offline', 'status' => 'paid', 'paid_at' => now(),
        ]);
        app(Entitlements::class)->grant($order);
        DB::table('payments')->insert(['order_id' => $order->id, 'reference' => Crypt::encryptString('0000123456'),
            'reference_digest' => hash('sha256', 'sample'), 'upi_app' => 'gpay']);

        foreach (['brand_admin' => '0000123456', 'moderator' => ''] as $role => $reference) {
            $file = \App\Filament\MemberDirectoryExport::download(User::whereKey($profile->user_id)->with('profile'),
                $this->staff('workbook-'.$role, $role), ['approved' => 'Approved'])->getFile()->getPathname();
            $reader = new \OpenSpout\Reader\XLSX\Reader;
            $reader->open($file);
            try {
                $rows = [];
                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        $rows[] = $row->toArray();
                    }
                }
                $this->assertCount(26, $rows[0]);
                $this->assertSame('SL No', $rows[0][0]);
                $this->assertSame('Expiry Date', $rows[0][25]);
                $this->assertSame([1, 'Sample Parent', 2, 'Mesham', 'Aswini', 'Silver', 999, 'Google Pay', $reference],
                    array_map(fn ($index) => $rows[1][$index] ?? null, [0, 7, 9, 16, 17, 20, 22, 23, 24]));
                $this->assertNotEmpty($rows[1][25]);
            } finally {
                $reader->close();
                unlink($file);
            }
        }
    }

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

    public function test_membership_upgrade_carries_unused_time_and_both_balances_once(): void
    {
        $this->seed();
        config(['matrimony.offline_transfer.tamizhan' => 'Synthetic payment instructions']);
        [$member] = $this->member('upgrade-member');
        $finance = $this->staff('upgrade-finance', 'finance');
        $gold = $this->submit($member, $this->payment('membership', 'gold', 'TEST-UPGRADE-001'));
        $this->review($finance, $gold, 'paid');
        DB::table('subscriptions')->where('order_id', $gold->id)->update(['contact_remaining' => 12, 'boost_remaining' => 2]);
        $oldExpiry = CarbonImmutable::parse(DB::table('subscriptions')->where('order_id', $gold->id)->value('ends_at'));
        $this->travel(10)->days();
        $member = $gold->user->createToken('member', ['member'])->plainTextToken;

        $this->withSession(['matrimony.member_token' => $member])->get('/billing')->assertOk()
            ->assertSeeText('Upgrade membership')->assertSeeText('No. of Days')->assertSee('<dd>90</dd>', false)->assertSee('<dd>180</dd>', false)->assertSee('<dd>365</dd>', false)
            ->assertSeeText($oldExpiry->setTimezone('Asia/Kolkata')->format('d M Y, g:i A').' IST')->assertDontSeeText('Duration Hours');
        $platinum = $this->submit($member, $this->payment('membership', 'platinum', 'TEST-UPGRADE-002'));
        $this->review($finance, $platinum, 'paid');
        $this->review($finance, $platinum, 'paid');
        $newExpiry = $oldExpiry->addHours($platinum->duration_hours)->toDateTimeString();
        $this->assertDatabaseCount('subscriptions', 2);
        $this->requestAs($member, 'GET', '/orders')->assertOk()
            ->assertJsonPath('membership.contact_remaining', 162)->assertJsonPath('membership.boost_remaining', 12)
            ->assertJsonPath('membership.ends_at', $newExpiry)->assertJsonPath('orders.0.package_expires_at', $newExpiry);
    }

    public function test_package_expiry_alerts_the_member_and_brand_admin_once(): void
    {
        $this->seed();
        config(['matrimony.offline_transfer.tamizhan' => 'Synthetic payment instructions']);
        [$member] = $this->member('expiry-member');
        $finance = $this->staff('expiry-finance', 'finance');
        $admin = $this->staff('expiry-admin', 'brand_admin');
        $this->staff('foreign-expiry-admin', 'brand_admin', 'indianmatrimony');
        $order = $this->submit($member, $this->payment('membership', 'silver', 'TEST-EXPIRY-001'));
        $this->review($finance, $order, 'paid');
        DB::table('subscriptions')->where('order_id', $order->id)->update(['ends_at' => now()->addDays(7)]);

        Queue::fake();
        app(SiteEmails::class)->scheduled();
        app(SiteEmails::class)->scheduled();
        $reminders = Queue::pushed(SendSiteEmail::class, fn (SendSiteEmail $mail) => str_contains($mail->subject, 'ends soon'));
        $this->assertEqualsCanonicalizing(['expiry-member@example.test', $admin->email], $reminders->pluck('recipient')->all());
        $this->assertStringContainsString($order->public_id, $reminders->firstWhere('recipient', $admin->email)->body);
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
