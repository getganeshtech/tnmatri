<?php

namespace Tests\Feature;

use App\Filament\Resources\ReportResource\Pages\ReviewReports;
use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CRM\Lead;
use App\Modules\CRM\LeadManagement;
use App\Modules\Profile\Photo;
use App\Modules\Search\ProfileDiscovery;
use App\Modules\Support\CaseReview;
use App\Modules\Support\Report;
use App\Modules\Support\Ticket;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_interest_acceptance_opens_one_private_conversation_and_blocking_revokes_access(): void
    {
        $this->seed();
        [$sender, $senderProfile] = $this->member('sender', withMembership: true);
        [$recipient, $recipientProfile] = $this->member('recipient', withMembership: true);
        [$outsider] = $this->member('outsider', withMembership: true);
        $interest = $this->memberRequest($sender, 'POST', '/interests', ['profile_id' => $recipientProfile])->assertCreated()->json('id');
        $this->memberRequest($sender, 'POST', '/interests', ['profile_id' => $recipientProfile])->assertOk()->assertJsonPath('id', $interest);
        $this->memberRequest($recipient, 'POST', '/interests', ['profile_id' => $senderProfile])->assertConflict();
        $this->memberRequest($sender, 'PATCH', "/interests/$interest", ['decision' => 'accepted'])->assertForbidden();
        $this->memberRequest($outsider, 'PATCH', "/interests/$interest", ['decision' => 'accepted'])->assertNotFound();
        $this->memberRequest($sender, 'GET', '/conversations')->assertJsonCount(0, 'data');
        $this->memberRequest($recipient, 'GET', '/interests')->assertJsonPath('data.0.direction', 'received');
        $this->memberRequest($recipient, 'GET', '/interests?summary=1')->assertExactJson(['total' => 1]);
        $this->memberRequest($sender, 'GET', '/interests?summary=1')->assertExactJson(['total' => 0]);
        $this->memberRequest($recipient, 'GET', '/notifications')->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.kind', 'interest_received');
        $this->memberRequest($outsider, 'GET', '/notifications')->assertJsonCount(0, 'data');
        $this->memberRequest($recipient, 'POST', '/notifications/read-all')->assertNoContent();
        $this->memberRequest($recipient, 'GET', '/notifications')->assertJsonPath('unread', 0);

        $thread = $this->memberRequest($recipient, 'PATCH', "/interests/$interest", ['decision' => 'accepted'])->assertOk()->json('conversation');
        $this->memberRequest($recipient, 'PATCH', "/interests/$interest", ['decision' => 'accepted'])->assertOk()->assertJsonPath('conversation', $thread);
        $this->assertDatabaseCount('conversations', 1);
        $path = "/conversations/$thread/messages";
        $message = ['client_id' => Str::uuid()->toString(), 'body' => 'Synthetic private message'];
        $id = $this->memberRequest($sender, 'POST', $path, $message)->assertCreated()->json('id');
        $this->memberRequest($sender, 'POST', $path, $message)->assertOk()->assertJsonPath('id', $id);
        $this->memberRequest($sender, 'POST', $path, array_replace($message, ['body' => 'Different content']))->assertConflict();
        $this->assertDatabaseCount('messages', 1);
        $this->assertStringNotContainsString($message['body'], DB::table('messages')->value('body'));
        $this->memberRequest($outsider, 'GET', $path)->assertNotFound();
        $this->memberRequest($recipient, 'GET', $path)->assertOk()->assertJsonPath('messages.0.body', $message['body'])
            ->assertJsonPath('messages.0.mine', false);
        $this->memberRequest($recipient, 'GET', '/conversations')->assertJsonPath('data.0.unread', 1);
        $this->memberRequest($recipient, 'POST', "/conversations/$thread/read", ['through' => $id])->assertNoContent();
        $this->memberRequest($recipient, 'GET', '/conversations')->assertJsonPath('data.0.unread', 0);

        $this->memberRequest($sender, 'PATCH', '/profile/me/visibility', ['discoverable' => false])->assertOk();
        $this->memberRequest($recipient, 'POST', "/profiles/$senderProfile/block")->assertNoContent();
        $this->memberRequest($sender, 'GET', $path)->assertNotFound();
        $this->memberRequest($recipient, 'POST', $path, $message)->assertNotFound();
        $this->memberRequest($sender, 'GET', '/conversations')->assertJsonCount(0, 'data');
        $this->memberRequest($recipient, 'GET', '/interests')->assertJsonCount(0, 'data');
        $this->memberRequest($recipient, 'GET', '/interests?summary=1')->assertExactJson(['total' => 0]);
    }

    public function test_member_can_accept_an_interest_from_the_website_form(): void
    {
        $this->seed();
        [$sender] = $this->member('web-sender', withMembership: true);
        [$recipient, $recipientProfile] = $this->member('web-recipient', withMembership: true);
        $interest = $this->memberRequest($sender, 'POST', '/interests', ['profile_id' => $recipientProfile])->assertCreated()->json('id');
        $action = '/actions/interest-decision';
        $this->withSession(['matrimony.member_token' => $recipient])->get('/interests')
            ->assertOk()->assertSee($action)->assertSee('name="_method" value="PATCH"', false);

        $this->get($action.'?interest_id='.$interest.'&decision=accepted')->assertRedirect('/interests');
        $this->assertDatabaseCount('conversations', 0);

        $this->from('/interests')->post($action, [
            '_method' => 'PATCH', 'interest_id' => $interest, 'decision' => 'accepted',
        ])->assertRedirect('/interests')->assertSessionHas('success');

        $this->get('/interests')->assertOk()->assertSee('Received · Accepted')->assertSee('Open conversation');
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_declined_or_withdrawn_interests_cannot_create_conversations(): void
    {
        $this->seed();
        [$sender] = $this->member('sender', withMembership: true);
        [$recipient, $profile] = $this->member('recipient', withMembership: true);
        [$secondRecipient, $secondProfile] = $this->member('second', withMembership: true);
        $first = $this->memberRequest($sender, 'POST', '/interests', ['profile_id' => $profile])->assertCreated()->json('id');
        $second = $this->memberRequest($sender, 'POST', '/interests', ['profile_id' => $secondProfile])->assertCreated()->json('id');
        $this->memberRequest($recipient, 'PATCH', "/interests/$first", ['decision' => 'declined'])->assertOk()
            ->assertJsonPath('conversation', null);
        $this->memberRequest($sender, 'PATCH', "/interests/$second", ['decision' => 'withdrawn'])->assertOk();
        $this->memberRequest($secondRecipient, 'PATCH', "/interests/$second", ['decision' => 'accepted'])->assertConflict();
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_shortlist_is_private_idempotent_and_respects_brand_and_visibility(): void
    {
        $this->seed();
        [$viewer] = $this->member('viewer');
        [$target, $profile] = $this->member('target');
        [, $foreign] = $this->member('foreign', 'indianmatrimony');
        $this->memberRequest($viewer, 'POST', '/shortlists', ['profile_id' => $foreign])->assertNotFound();
        $this->memberRequest($viewer, 'POST', '/shortlists', ['profile_id' => $profile])->assertNoContent();
        $this->memberRequest($viewer, 'POST', '/shortlists', ['profile_id' => $profile])->assertNoContent();
        $this->assertDatabaseCount('shortlists', 1);
        $this->memberRequest($target, 'GET', '/shortlists')->assertJsonCount(0, 'data');
        $this->memberRequest($viewer, 'GET', '/shortlists')->assertJsonPath('data.0.id', $profile);
        $this->memberRequest($target, 'PATCH', '/profile/me/visibility', ['discoverable' => false])->assertOk();
        $this->memberRequest($viewer, 'GET', '/shortlists')->assertJsonCount(0, 'data');
        $this->memberRequest($viewer, 'DELETE', "/shortlists/$profile")->assertNoContent();
        $this->assertDatabaseCount('shortlists', 0);
    }

    private function member(string $label, string $slug = 'tamizhan', bool $withMembership = false): array
    {
        $brand = Brand::where('slug', $slug)->sole();
        $id = Str::ulid()->toString();
        $user = User::create([
            'brand_id' => $brand->id, 'email' => $label.'@example.test',
            'password' => 'synthetic-passphrase', 'email_verified_at' => now(),
        ]);
        $user->profile()->create([
            'brand_id' => $brand->id, 'public_id' => $id, 'answers' => [], 'status' => 'approved',
            'discoverable' => true, 'display_name' => ucfirst($label), 'city' => 'Chennai', 'date_of_birth' => '1995-01-01',
        ]);
        if ($withMembership) {
            $this->grantMembership($user);
        }

        return [$user->createToken('member', ['member'])->plainTextToken, $id];
    }

    public function test_photo_content_stays_private_until_review_and_is_revoked_after_blocking(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is needed for image normalization.');
        }
        $this->seed();
        Storage::fake('local');
        [$owner, $ownerProfile] = $this->member('owner');
        [$viewer] = $this->member('viewer');
        $this->app['auth']->forgetGuards();
        $upload = $this->post('/api/v1/photos', [
            'image' => UploadedFile::fake()->image('sample.png', 800, 400), 'visibility' => 'members',
        ], ['X-Matrimony-Brand' => 'tamizhan', 'Authorization' => 'Bearer '.$owner, 'Accept' => 'application/json']);
        $id = $upload->assertCreated()->assertJsonPath('status', 'pending')->json('public_id');
        $this->memberRequest($viewer, 'GET', "/photos/$id")->assertNotFound();
        $this->memberRequest($owner, 'GET', "/photos/$id")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $photo = Photo::where('public_id', $id)->sole();
        $watermarked = imagecreatefromstring($photo->bytes());
        $this->assertLessThan(18, imagecolorat($watermarked, 700, 300) & 255);
        $lightPixels = 0;
        for ($y = 340; $y < 400; $y++) {
            for ($x = 550; $x < 800; $x++) {
                $lightPixels += (imagecolorat($watermarked, $x, $y) & 255) > 160 ? 1 : 0;
            }
        }
        $this->assertGreaterThan(30, $lightPixels);
        $photo->update(['status' => 'approved']);
        $this->memberRequest($viewer, 'GET', "/profiles/$ownerProfile")->assertOk()->assertJsonPath('photo', $id);
        $this->memberRequest($viewer, 'GET', "/photos/$id")->assertOk();
        $this->memberRequest($viewer, 'POST', "/profiles/$ownerProfile/block")->assertNoContent();
        $this->memberRequest($viewer, 'GET', "/photos/$id")->assertNotFound();
        $this->memberRequest($viewer, 'DELETE', "/photos/$id")->assertNotFound();
        $this->memberRequest($owner, 'DELETE', "/photos/$id")->assertNoContent();
        Storage::disk('local')->assertMissing($photo->path);
    }

    public function test_member_can_submit_a_photo_batch_from_the_website_form(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is needed for image normalization.');
        }
        $this->seed();
        Storage::fake('local');
        [$token] = $this->member('bulk-gallery-owner');
        $this->withSession(['matrimony.member_token' => $token])
            ->from('/profile/photos')->post('/actions/photo-upload', [
                'visibility' => 'members',
                'images' => [
                    UploadedFile::fake()->image('portrait.jpg'),
                    UploadedFile::fake()->image('gallery.png'),
                    UploadedFile::fake()->create('invalid.pdf', 5, 'application/pdf'),
                ],
            ])->assertRedirect('/profile/photos')->assertSessionHas('error', fn ($message) => str_contains($message, '2 of 3 uploaded.'));
        $this->assertSame(2, Photo::where('status', 'pending')->count());
        $this->get('/profile/photos')->assertOk()->assertSee('name="images[]"', false)->assertSee('6</span> of 8 slots open', false);
    }

    public function test_gallery_accepts_eight_photos_and_uses_the_approved_primary(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is needed for image normalization.');
        }
        $this->seed();
        Storage::fake('local');
        [$token, $profile] = $this->member('gallery-owner');
        [$viewer] = $this->member('gallery-viewer');
        $headers = ['X-Matrimony-Brand' => 'tamizhan', 'Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $upload = function () use ($headers) {
            $this->app['auth']->forgetGuards();

            return $this->post('/api/v1/photos', ['image' => UploadedFile::fake()->image('photo.jpg', 3000, 400), 'visibility' => 'members'], $headers);
        };
        for ($i = 0; $i < 8; $i++) {
            $photo = $upload()->assertCreated()->json('public_id');
        }
        $upload()->assertConflict();
        $this->memberRequest($viewer, 'POST', "/photos/$photo/primary")->assertNotFound();
        $this->memberRequest($token, 'POST', "/photos/$photo/primary")->assertNoContent();
        $this->memberRequest($token, 'POST', "/photos/$photo/primary")->assertNoContent();
        $this->memberRequest($token, 'GET', '/photos')->assertJsonCount(8, 'data')->assertJsonPath('data.0.is_primary', true);
        $this->memberRequest($viewer, 'GET', "/photos/$photo")->assertNotFound();
        Photo::where('public_id', $photo)->update(['status' => 'approved']);
        $this->memberRequest($viewer, 'GET', "/profiles/$profile")->assertJsonPath('photo', $photo);

        $staff = StaffUser::create([
            'brand_id' => Brand::where('slug', 'tamizhan')->sole()->id, 'role' => 'moderator',
            'email' => 'photo-reviewer@example.test', 'name' => 'Photo reviewer', 'password' => 'synthetic-passphrase',
        ]);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('moderation'));
        $this->actingAs($staff, 'staff');
        \Livewire\Livewire::test(\App\Filament\Resources\PhotoResource\Pages\ReviewPhotos::class)
            ->assertCanSeeTableRecords(Photo::where('status', 'pending')->get())
            ->assertSee('Member ID')->assertSee('View image');
    }

    public function test_member_profile_renders_only_approved_photos_and_formats_birth_and_family_details(): void
    {
        $this->seed();
        Storage::fake('local');
        Storage::disk('local')->put('profile-fixture.jpg', file_get_contents(resource_path('tamizhan-invoice-logo.jpg')));
        [, $profileId] = $this->member('photo-owner');
        [$viewer, $viewerProfileId] = $this->member('photo-viewer');
        \App\Modules\Profile\Profile::where('public_id', $viewerProfileId)->sole()->update([
            'gender' => 'woman', 'answers' => [7 => ['preferred_city' => 'Chennai']],
        ]);
        $profile = \App\Modules\Profile\Profile::where('public_id', $profileId)->sole();
        $profile->update(['gender' => 'man', 'answers' => [
            2 => ['community' => 'agamudiyar'],
            4 => ['brothers' => 'two', 'sisters' => 'none', 'family_summary' => 'traditional, middle_class',
                'lifestyle_summary' => ['family_oriented', 'career_focused'], 'interests' => 'reading, movies'],
            5 => ['birth_city' => 'Villupuram', 'rasi' => 0, 'nakshatra' => '0', 'nakshatra_pada' => 2],
        ]]);
        $createPhoto = fn (string $visibility, string $status) => Photo::create([
            'public_id' => (string) Str::ulid(), 'brand_id' => $profile->brand_id, 'user_id' => $profile->user_id,
            'path' => 'profile-fixture.jpg', 'visibility' => $visibility, 'status' => $status,
        ]);
        $other = $createPhoto('members', 'approved')->public_id;
        $primary = $createPhoto('members', 'approved');
        $primary->forceFill(['is_primary' => true])->save();
        $pending = $createPhoto('members', 'pending')->public_id;
        $private = $createPhoto('owner', 'private')->public_id;

        $this->memberRequest($viewer, 'GET', "/profiles/$profileId")->assertOk()
            ->assertJsonPath('photo', $primary->public_id)
            ->assertJsonPath('gallery', [$primary->public_id, $other])
            ->assertJsonPath('detail.birth.rasi', 'Mesham')
            ->assertJsonPath('detail.birth.nakshatra', 'Aswini')
            ->assertJsonPath('detail.birth.padham', '2nd padham');

        $this->get("/profiles/$profileId/print")->assertRedirect();
        $page = $this->withSession(['matrimony.member_token' => $viewer])->get("/profiles/$profileId")->assertOk()
            ->assertSee('/member-photos/'.$primary->public_id)->assertSee('/member-photos/'.$other)
            ->assertSee('/profile-preview/'.$profile->profile_code)->assertSee('/profiles/'.$profileId.'/print')
            ->assertDontSee($pending)->assertDontSee($private)->assertDontSee('middle_class')->assertDontSee('family_oriented');
        foreach (['Man', 'Agamudiyar', 'Two', 'None', 'Middle Class', 'Family Oriented', 'Career Focused', 'Reading', 'Movies', 'Mesham', 'Aswini', '2nd Padham'] as $text) {
            $page->assertSeeText($text);
        }
        $this->get("/report/$profileId")->assertOk()->assertSeeText('Confidential report');
        $this->get('/discover?city=Chennai')->assertOk()->assertSeeText('Your profile')
            ->assertSee('form="discover-filter-form"', false)->assertSee('class="result-grid profile-results"', false)
            ->assertSee('class="candidate candidate-home"', false)->assertSee('Education Qualification:')
            ->assertSee('/member-photos/'.$primary->public_id)->assertSee('/profiles/'.$profileId)
            ->assertSee(route('web.action', ['action' => 'interest']))
            ->assertSee(route('web.action', ['action' => 'shortlist-add']));
        $this->get('/matches')->assertOk()->assertSee('class="candidate candidate-home"', false)->assertSee('/profiles/'.$profileId);
        $this->get("/profiles/$profileId/print")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Download PDF')->assertSeeText('Rasi')->assertSee('data:image/jpeg;base64,')
            ->assertSeeText('Print language')->assertSee('photo-sheet')
            ->assertDontSee($profile->user->email);
        $pdf = $this->get("/profiles/$profileId/print?download=1")->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload($profile->profile_code.'-Profile-A4.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $pdf->getContent()));
        $this->get("/profiles/$profileId/print?lang=ta")->assertOk()->assertSee('<html lang="ta">', false)
            ->assertSeeText('பிறப்பு விவரங்கள்')->assertSeeText('மேஷம்')->assertSeeText('விழுப்புரம்')->assertSeeText('அச்சிடு / PDF ஆகச் சேமி')
            ->assertSee('photo-sheet');
        $profile->update(['display_name' => 'அருண்']);
        $this->get("/profiles/$profileId/print?download=1")->assertOk()
            ->assertSeeText('அருண்')->assertSeeText('Use Print / Save as PDF to preserve the profile text.');
        $this->memberRequest($viewer, 'POST', "/profiles/$profileId/block")->assertNoContent();
        $this->get("/profiles/$profileId")->assertNotFound();
        $this->get("/profiles/$profileId/print?download=1")->assertNotFound();
    }

    public function test_guest_conversations_are_private_to_the_browser_and_reach_brand_staff(): void
    {
        $this->seed();
        $cookieName = 'matrimony_support_guest';
        $this->get('/support')->assertRedirect('/support/guest');
        $cookie = $this->get('/support/guest')->assertOk()->assertSee('Guest support')->getCookie($cookieName);
        $this->assertTrue($cookie->isHttpOnly());
        $ownerToken = $cookie->getValue();
        $body = '<script>visitor sample</script>';
        $this->withCookie($cookieName, $ownerToken)->post('/support/guest', [
            'topic' => 'account', 'subject' => 'Guest help', 'body' => $body,
        ])->assertRedirect(url('/support/guest').'#support-conversations');

        $ticket = Ticket::sole();
        $this->assertNull($ticket->user_id);
        $this->assertSame(hash('sha256', $ownerToken), $ticket->guest_session_hash);
        $this->assertStringNotContainsString($body, DB::table('support_tickets')->value('body'));
        $this->get('/support/guest/conversations')->assertOk()->assertSee($body)->assertDontSee($body, false);

        $this->withCookie($cookieName, Str::random(48))->get('/support/guest/conversations')->assertOk()->assertDontSee('Guest help');
        $this->post('/support/guest/'.$ticket->public_id.'/reply', ['body' => 'Unrelated visitor'])->assertNotFound();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $support = StaffUser::create([
            'brand_id' => $brand->id, 'role' => 'support', 'email' => 'guest-support@example.test',
            'name' => 'Support operator', 'password' => 'synthetic-passphrase',
        ]);
        $review = app(CaseReview::class);
        $review->reply($support, $ticket->id, 'Staff answer');
        $this->withCookie($cookieName, $ownerToken)->get('/support/guest/conversations')
            ->assertOk()->assertSee('Staff answer')->assertSee('Awaiting member');
        $this->post('/support/guest/'.$ticket->public_id.'/reply', ['body' => 'Guest follow-up'])->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status);
        $review->setTicketStatus($support, $ticket->id, 'closed');
        $this->post('/support/guest/'.$ticket->public_id.'/reply', ['body' => 'Reply after closure'])->assertConflict();

        $user = User::create(['brand_id' => $brand->id, 'email' => 'support-without-profile@example.test', 'password' => 'synthetic-passphrase']);
        $this->withSession(['matrimony.member_token' => $user->createToken('member', ['member'])->plainTextToken])
            ->get('/support')->assertOk()->assertSee('Message the support team')->assertDontSee('Guest help');
        $this->post('/actions/ticket', ['topic' => 'account', 'subject' => 'Member without profile', 'body' => 'Member message'])->assertRedirect();
        $this->get('/support/conversations')->assertOk()->assertSee('Member without profile')->assertDontSee('Guest help');
    }

    public function test_member_tickets_and_safety_reports_have_separate_scoped_queues(): void
    {
        $this->seed();
        [$viewer] = $this->member('viewer');
        [$another, $profile] = $this->member('reported');
        $ticket = $this->memberRequest($viewer, 'POST', '/support/tickets', ['topic' => 'billing', 'subject' => 'Test issue', 'body' => 'Sensitive test details'])
            ->assertCreated()->json('public_id');
        $this->assertStringNotContainsString('Sensitive test details', DB::table('support_tickets')->value('body'));
        $this->memberRequest($another, 'GET', '/support/tickets')->assertJsonCount(0, 'data');
        $this->memberRequest($viewer, 'POST', "/profiles/$profile/report", ['reason' => 'harassment'])->assertCreated();
        $this->memberRequest($viewer, 'POST', "/profiles/$profile/report", ['reason' => 'harassment'])->assertConflict();
        $support = StaffUser::create([
            'brand_id' => Brand::where('slug', 'tamizhan')->sole()->id, 'role' => 'support',
            'email' => 'support@staff.example.test', 'name' => 'Support', 'password' => 'synthetic-passphrase',
        ]);
        app(CaseReview::class)->reply($support, Ticket::where('public_id', $ticket)->sole()->id, 'Synthetic reply');
        $this->memberRequest($viewer, 'GET', '/support/tickets')->assertJsonPath('data.0.reply', 'Synthetic reply');
        $this->assertDatabaseHas('audit_logs', ['action' => 'ticket.answered']);
        $case = Ticket::where('public_id', $ticket)->sole();
        $this->memberRequest($another, 'POST', "/support/tickets/$ticket/replies", ['body' => 'Unrelated reply'])->assertNotFound();
        $this->memberRequest($viewer, 'POST', "/support/tickets/$ticket/replies", ['body' => 'Member follow-up'])->assertCreated();
        $this->assertSame('open', $case->fresh()->status);
        $this->actingAs($support, 'staff');
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('moderation'));
        $panel = \Livewire\Livewire::test(\App\Filament\Resources\TicketResource\Pages\ReviewTickets::class)
            ->assertCanSeeTableRecords([$case]);
        $reply = \Filament\Actions\Testing\TestAction::make('reply')->table($case);
        $panel->callAction($reply, data: ['reply' => 'Second support reply'])->assertHasNoActionErrors();
        $this->memberRequest($viewer, 'GET', '/support/tickets')->assertJsonCount(3, 'data.0.messages')
            ->assertJsonPath('data.0.messages.0.body', 'Synthetic reply')->assertJsonPath('data.0.messages.1.body', 'Member follow-up')
            ->assertJsonPath('data.0.messages.2.body', 'Second support reply');
        app(CaseReview::class)->setTicketStatus($support, $case->id, 'closed');
        $this->travel(1)->minutes();
        $this->memberRequest($viewer, 'POST', "/support/tickets/$ticket/replies", ['body' => 'Closed follow-up'])->assertConflict();
        $this->travelBack();
        app(CaseReview::class)->setTicketStatus($support, $case->id, 'open');
        $this->assertSame('open', $case->fresh()->status);
    }

    public function test_safety_reports_queue_renders_searches_and_resolves_cases(): void
    {
        $this->seed();
        [$viewer] = $this->member('reporter');
        [, $profile] = $this->member('reported');
        $moderator = StaffUser::create([
            'brand_id' => Brand::where('slug', 'tamizhan')->sole()->id,
            'role' => 'moderator',
            'email' => 'moderator@staff.example.test',
            'name' => 'Moderator',
            'password' => 'synthetic-passphrase',
        ]);

        $this->memberRequest($viewer, 'POST', "/profiles/$profile/report", [
            'reason' => 'payment_request', 'details' => 'Synthetic report details',
        ])->assertCreated();
        $report = Report::with('subject')->sole();

        $moderator->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->actingAs($moderator, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));

        $this->get('/admin/reports')->assertOk()->assertSee('css/admin-safety-reports.css');

        $queue = Livewire::test(ReviewReports::class)
            ->assertSee('Safety Reports')
            ->assertSee('Open Reports')
            ->assertSee('fi-ta-table-stacked-on-mobile', escape: false)
            ->assertSee('Payment Request')
            ->assertSee($report->subject->profile_code)
            ->searchTable('unmatched report ID')->assertSee('No matching reports')
            ->searchTable($report->subject->public_id)->assertCanSeeTableRecords([$report])
            ->searchTable($report->subject->profile_code)->assertCanSeeTableRecords([$report])
            ->searchTable($report->public_id)->assertCanSeeTableRecords([$report]);

        $resolve = TestAction::make('resolve')->table($report);
        $queue->mountAction($resolve)->assertActionMounted($resolve)
            ->setActionData(['outcome' => 'Reviewed'])->callMountedAction()->assertHasNoActionErrors()
            ->searchTable('')->assertSee('No open reports');

        $this->assertSame('resolved', $report->fresh()->status);
    }

    public function test_saved_searches_and_deactivation_are_member_owned(): void
    {
        $this->seed();
        [$member, $profile] = $this->member('member');
        [$viewer] = $this->member('viewer');
        $search = $this->memberRequest($member, 'POST', '/saved-searches', ['label' => 'Chennai members', 'city' => 'chennai', 'age_min' => 21, 'age_max' => 120])
            ->assertOk()->json('id');
        $this->memberRequest($viewer, 'DELETE', "/saved-searches/$search")->assertNoContent();
        $this->memberRequest($member, 'GET', '/saved-searches')->assertJsonPath('data.0.id', $search);
        $this->memberRequest($viewer, 'GET', '/profiles/search?city=chennai&age_min=21&age_max=120')
            ->assertOk()->assertJsonPath('data.0.id', $profile);
        $this->memberRequest($member, 'POST', '/profile/me/deactivate', ['confirm' => true])->assertOk();
        $this->memberRequest($member, 'GET', '/profile/me')->assertUnauthorized();
        $this->memberRequest($viewer, 'GET', "/profiles/$profile")->assertNotFound();
        $user = User::where('email', 'member@example.test')->sole();
        $renewed = $user->createToken('member', ['member'])->plainTextToken;
        $this->memberRequest($renewed, 'POST', '/profile/me/resume')->assertOk()->assertJsonPath('status', 'approved');
        $this->memberRequest($viewer, 'GET', "/profiles/$profile")->assertOk();
    }

    public function test_assisted_queue_only_operates_while_the_member_consents(): void
    {
        $this->seed();
        [$member] = $this->member('member');
        [, $candidate] = $this->member('candidate');
        $this->memberRequest($member, 'POST', '/assisted', ['consent' => false])->assertUnprocessable();
        $this->memberRequest($member, 'POST', '/assisted', ['consent' => true])->assertCreated();
        $this->memberRequest($member, 'POST', '/assisted', ['consent' => true])->assertOk();
        $lead = Lead::sole();
        $brand = Brand::where('slug', 'tamizhan')->sole();
        $admin = StaffUser::create(['brand_id' => $brand->id, 'role' => 'brand_admin', 'name' => 'Admin', 'email' => 'admin@staff.example.test', 'password' => 'synthetic-passphrase']);
        $manager = StaffUser::create(['brand_id' => $brand->id, 'role' => 'relationship_manager', 'name' => 'Manager', 'email' => 'manager@staff.example.test', 'password' => 'synthetic-passphrase']);
        $crm = app(LeadManagement::class);
        $crm->assign($admin, $lead->id, $manager->id);
        $crm->followUp($manager, $lead->id, 'contacted', 'Synthetic note');
        $crm->curate($manager, $lead->id, $candidate, app(ProfileDiscovery::class));
        $this->memberRequest($member, 'GET', '/assisted')->assertJsonPath('data.0.id', $candidate)
            ->assertJsonPath('status', 'contacted');
        $this->memberRequest($member, 'DELETE', '/assisted')->assertNoContent();
        $this->memberRequest($member, 'GET', '/assisted')->assertJsonPath('status', 'withdrawn')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'crm.curated', 'staff_user_id' => $manager->id]);
    }

    private function memberRequest(string $token, string $method, string $path, array $payload = []): TestResponse
    {
        app('auth')->forgetGuards();

        return $this->json($method, '/api/v1'.$path, $payload, [
            'X-Matrimony-Brand' => 'tamizhan', 'Authorization' => 'Bearer '.$token,
        ]);
    }
}
