<?php

namespace App\Modules\Events;

use App\Filament\StaffUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BookingWorkflow
{
    public function update(StaffUser $staff, EventBooking $booking, array $data): EventBooking
    {
        return DB::transaction(function () use ($staff, $booking, $data): EventBooking {
            $actor = StaffUser::query()->lockForUpdate()->find($staff->id);
            abort_unless($actor?->allows('brand_admin', 'support'), 403);
            $current = EventBooking::query()->where('brand_id', $actor->brand_id)->lockForUpdate()->findOrFail($booking->id);

            $next = Validator::make($data, [
                'status' => ['required', Rule::in($current->nextStatuses())],
                'quote_rupees' => ['nullable', 'required_if:status,quoted,booked,completed', 'integer', 'between:1,100000000'],
                'event_date' => ['nullable', 'required_if:status,booked,completed', 'date_format:Y-m-d'],
                'quote_notes' => ['nullable', 'string', 'max:3000'],
            ], [
                'status.in' => 'This booking has changed. Reopen it and select an available status.',
            ])->validate();

            if ($next['status'] === 'booked' && $current->booked_at === null) {
                $next['booked_at'] = now();
            }
            $oldQuote = $current->only(['quote_rupees', 'quote_notes']);
            if (array_key_exists('quote_notes', $next) && $next['quote_notes'] === $oldQuote['quote_notes']) {
                unset($next['quote_notes']);
            }
            $current->fill($next);
            if ($current->isDirty()) {
                if ((int) $oldQuote['quote_rupees'] > 0 && ! $current->quotations()->exists()) {
                    $current->quotations()->create([
                        'amount_rupees' => $oldQuote['quote_rupees'], 'notes' => $oldQuote['quote_notes'], 'created_at' => $current->updated_at,
                    ]);
                }
                if ((int) $current->quote_rupees > 0 && $current->isDirty(['quote_rupees', 'quote_notes'])) {
                    $current->quotations()->create(['amount_rupees' => $current->quote_rupees, 'notes' => $current->quote_notes]);
                }
                $current->save();
                DB::table('audit_logs')->insert([
                    'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id,
                    'subject_public_id' => $current->public_id, 'action' => 'event_booking.'.$current->status,
                    'created_at' => now(),
                ]);
            }

            return $current;
        }, 3);
    }
}
