<?php

namespace App\Modules\Events;

use App\Filament\StaffUser;

class EventBookingPolicy
{
    public function viewAny(StaffUser $staff): bool
    {
        return $staff->allows('brand_admin', 'support');
    }

    public function view(StaffUser $staff, EventBooking $booking): bool
    {
        return $this->viewAny($staff) && (int) $staff->brand_id === (int) $booking->brand_id;
    }

    public function update(StaffUser $staff, EventBooking $booking): bool
    {
        return $this->view($staff, $booking) && $booking->nextStatuses() !== [];
    }
}
