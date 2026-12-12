<?php

namespace App\Modules\Events;

use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[UsePolicy(EventBookingPolicy::class)]
class EventBooking extends Model
{
    use HasUlids;

    public const KINDS = ['engagement' => 'Engagement', 'wedding' => 'Wedding', 'reception' => 'Reception', 'other' => 'Other event'];

    public const VENUE_STATUSES = ['confirmed' => 'Venue confirmed', 'shortlisting' => 'Still deciding', 'need_help' => 'Need help finding a venue'];

    public const SERVICES = [
        'catering' => 'Catering', 'decoration' => 'Decoration and lighting', 'orchestra' => 'Live orchestra',
        'ceremony_music' => 'Traditional ceremony music', 'dj' => 'DJ and sound system',
        'photo_video' => 'Photography and video', 'drone_shoot' => 'Drone shoot', 'venue' => 'Venue coordination',
        'guest_logistics' => 'Guest transport or accommodation', 'other' => 'Other arrangements',
    ];

    public const STATUSES = [
        'new' => 'New enquiry', 'pending' => 'Pending', 'in_review' => 'In review', 'approved' => 'Approved',
        'rejected' => 'Rejected', 'quoted' => 'Quoted', 'booked' => 'Booked', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    public const ENQUIRY_STATUSES = ['new', 'pending', 'in_review', 'approved', 'rejected'];
    public const BOOKING_STATUSES = ['booked', 'completed'];

    public function quotations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EventQuotation::class)->orderBy('id');
    }

    protected $fillable = [
        'brand_id', 'client_id', 'kind', 'event_date', 'city', 'venue', 'venue_status', 'guest_count', 'budget_rupees', 'services',
        'contact_name', 'contact_phone', 'alternate_phone', 'contact_address', 'contact_email', 'request_notes',
        'status', 'quote_rupees', 'quote_notes', 'booked_at',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date', 'booked_at' => 'datetime', 'services' => 'array', 'venue' => 'encrypted',
            'contact_name' => 'encrypted', 'contact_phone' => 'encrypted', 'contact_email' => 'encrypted',
            'alternate_phone' => 'encrypted', 'contact_address' => 'encrypted',
            'request_notes' => 'encrypted', 'quote_notes' => 'encrypted',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function nextStatuses(): array
    {
        return match ($this->status) {
            'new', 'pending', 'in_review' => [$this->status, 'pending', 'in_review', 'approved', 'rejected', 'quoted', 'cancelled'],
            'approved', 'quoted' => [$this->status, 'pending', 'in_review', 'approved', 'rejected', 'quoted', 'booked', 'cancelled'],
            'booked' => ['booked', 'completed', 'cancelled'],
            default => [],
        };
    }
}
