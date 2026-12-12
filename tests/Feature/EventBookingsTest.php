<?php

namespace Tests\Feature;

use App\Filament\Resources\EventBookingResource\Pages\ManageEventBookings;
use App\Filament\StaffUser;
use App\Modules\Brand\Brand;
use App\Modules\Events\EventBooking;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class EventBookingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_quote_accepts_a_listed_or_custom_city(): void
    {
        $this->seed();
        $this->get('/events/quote')->assertOk()->assertSee('value="Chennai"', false)->assertSee('value="__other"', false);
        $this->from('/events/quote')->post('/actions/event-quote', $this->enquiry())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('event_bookings', ['city' => 'Chennai']);
        $this->from('/events/quote')->post('/actions/event-quote', array_replace($this->enquiry(), ['city' => '__other']))
            ->assertSessionHasErrors('other_city');
        $this->from('/events/quote')->post('/actions/event-quote', array_replace($this->enquiry(), [
            'city' => '__other', 'other_city' => 'Singapore',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('event_bookings', ['city' => 'Singapore']);
    }

    public function test_public_quote_requests_are_private_and_retry_safe(): void
    {
        $this->seed();
        $headers = ['X-Matrimony-Brand' => 'tamizhan'];
        $this->postJson('/api/v1/event-quotes', [], $headers)->assertJsonValidationErrors(['kind', 'services', 'contact_phone']);
        $payload = $this->enquiry();
        $this->postJson('/api/v1/event-quotes', array_replace($payload, ['venue_status' => 'confirmed', 'alternate_phone' => 'invalid']), $headers)
            ->assertJsonValidationErrors(['venue', 'alternate_phone']);
        $payload = array_replace($payload, [
            'venue_status' => 'confirmed', 'venue' => 'Sample Mandapam', 'guest_count' => 300, 'budget_rupees' => 200000,
            'alternate_phone' => '+91 (90000) 00002', 'contact_address' => '18 Sample Street, Example Nagar',
            'services' => array_keys(EventBooking::SERVICES),
        ]);
        $reference = $this->postJson('/api/v1/event-quotes', $payload, $headers)->assertCreated()
            ->assertJsonMissingPath('contact_phone')->assertJsonMissingPath('alternate_phone')
            ->assertJsonMissingPath('contact_address')->json('reference');
        $this->postJson('/api/v1/event-quotes', $payload, $headers)->assertOk()->assertJsonPath('reference', $reference);
        $this->assertDatabaseCount('event_bookings', 1);
        $booking = EventBooking::where('public_id', $reference)->sole();
        $this->assertSame('new', $booking->status);
        $this->assertSame('+919000000001', $booking->contact_phone);
        $this->assertSame('+919000000002', $booking->alternate_phone);
        $this->assertSame($payload['contact_address'], $booking->contact_address);
        $this->assertSame('confirmed', $booking->venue_status);
        $this->assertContains('drone_shoot', $booking->services);
        $this->assertStringNotContainsString('9000000001', DB::table('event_bookings')->value('contact_phone'));
        $this->assertStringNotContainsString('9000000002', DB::table('event_bookings')->value('alternate_phone'));
        $this->assertStringNotContainsString('Sample Street', DB::table('event_bookings')->value('contact_address'));
    }

    public function test_authorized_staff_can_quote_and_book_only_their_brand_requests(): void
    {
        $this->seed();
        foreach (['tamizhan', 'indianmatrimony'] as $slug) {
            $this->postJson('/api/v1/event-quotes', $this->enquiry() + ['venue_status' => 'need_help',
                'alternate_phone' => '9000000002', 'contact_address' => '18 Sample Street'], ['X-Matrimony-Brand' => $slug])->assertCreated();
        }

        $brand = Brand::where('slug', 'tamizhan')->sole();
        $booking = EventBooking::where('brand_id', $brand->id)->sole();
        $foreignBooking = EventBooking::where('brand_id', '!=', $brand->id)->sole();
        $this->actingAs(StaffUser::create([
            'brand_id' => $brand->id, 'name' => 'Events operator', 'email' => 'event-staff@example.test',
            'password' => 'synthetic-passphrase', 'role' => 'support',
        ]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('moderation'));

        $edit = TestAction::make('edit')->table($booking);
        $panel = Livewire::test(ManageEventBookings::class)->assertCanSeeTableRecords([$booking])
            ->assertCanNotSeeTableRecords([$foreignBooking]);
        $panel->mountAction(TestAction::make('view')->table($booking))
            ->assertSet('mountedActions.0.data.alternate_phone', '9000000002')
            ->assertSet('mountedActions.0.data.contact_address', '18 Sample Street')
            ->assertSet('mountedActions.0.data.venue_status', 'need_help')->call('unmountAction');
        foreach (['pending', 'in_review', 'approved'] as $status) {
            $panel->callAction(TestAction::make($status)->table($booking))->assertHasNoActionErrors();
            $this->assertSame($status, $booking->refresh()->status);
        }
        $panel->mountAction($edit);
        $panel->set('mountedActions.0.data.status', 'quoted')->callMountedAction()->assertHasActionErrors(['quote_rupees']);
        $panel->set('mountedActions.0.data.quote_rupees', 25000)->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('quoted', $booking->refresh()->status);
        $panel->callAction(TestAction::make('quote')->table($booking), data: ['quote_rupees' => 27000, 'quote_notes' => 'Updated scope'])
            ->assertHasNoActionErrors();
        $this->assertSame([25000, 27000], $booking->quotations()->pluck('amount_rupees')->all());
        $panel->set('activeTab', 'quotations')->assertCanSeeTableRecords([$booking])->set('activeTab', 'all');

        $panel->mountAction($edit)->set('mountedActions.0.data.status', 'booked')->callMountedAction()
            ->assertHasActionErrors(['event_date']);
        $panel->set('mountedActions.0.data.event_date', now()->addMonth()->toDateString())
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('booked', $booking->refresh()->status);
        $this->assertNotNull($booking->booked_at);
        $this->assertSame(2, $booking->quotations()->count());
        $this->assertDatabaseHas('audit_logs', ['subject_public_id' => $booking->public_id, 'action' => 'event_booking.booked']);
        $this->assertSame('new', $foreignBooking->refresh()->status);

        $reference = $this->postJson('/api/v1/event-quotes', $this->enquiry(), ['X-Matrimony-Brand' => 'tamizhan'])
            ->assertCreated()->json('reference');
        $rejected = EventBooking::where('public_id', $reference)->sole();
        Livewire::test(ManageEventBookings::class)
            ->callAction(TestAction::make('rejected')->table($rejected))->assertHasNoActionErrors();
        $this->assertSame('rejected', $rejected->refresh()->status);
    }

    private function enquiry(): array
    {
        return [
            'client_id' => (string) Str::uuid(), 'kind' => 'engagement', 'city' => 'Chennai', 'guest_count' => 50,
            'services' => ['catering', 'decoration'], 'contact_name' => 'Test Enquiry', 'contact_phone' => '+91 90000 00001',
            'contact_email' => 'wedding-quote@example.test',
        ];
    }
}
