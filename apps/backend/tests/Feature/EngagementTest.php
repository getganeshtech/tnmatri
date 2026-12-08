<?php

namespace Tests\Feature;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CRM\Lead;
use App\Modules\CRM\LeadManagement;
use App\Modules\Profile\Photo;
use App\Modules\Search\ProfileDiscovery;
use App\Modules\Support\CaseReview;
use App\Modules\Support\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
        $photo->update(['status' => 'approved']);
        $this->memberRequest($viewer, 'GET', "/profiles/$ownerProfile")->assertOk()->assertJsonPath('photo', $id);
        $this->memberRequest($viewer, 'GET', "/photos/$id")->assertOk();
        $this->memberRequest($viewer, 'POST', "/profiles/$ownerProfile/block")->assertNoContent();
        $this->memberRequest($viewer, 'GET', "/photos/$id")->assertNotFound();
        $this->memberRequest($viewer, 'DELETE', "/photos/$id")->assertNotFound();
        $this->memberRequest($owner, 'DELETE', "/photos/$id")->assertNoContent();
        Storage::disk('local')->assertMissing($photo->path);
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
