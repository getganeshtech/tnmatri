<?php

namespace App\Modules\Events;

use App\Modules\Brand\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventQuotes
{
    public function __invoke(Request $request): JsonResponse
    {
        foreach (['contact_phone', 'alternate_phone'] as $contactNumber) {
            if (is_string($request->input($contactNumber))) {
                $request->merge([$contactNumber => preg_replace('/[ ()-]+/', '', $request->input($contactNumber))]);
            }
        }

        $data = $request->validate([
            'client_id' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(array_keys(EventBooking::KINDS))],
            'event_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'city' => ['required', 'string', 'max:80'],
            'venue_status' => ['nullable', Rule::in(array_keys(EventBooking::VENUE_STATUSES))],
            'venue' => ['nullable', 'required_if:venue_status,confirmed', 'string', 'max:150'],
            'guest_count' => ['nullable', 'integer', 'between:1,10000'],
            'budget_rupees' => ['nullable', 'integer', 'between:1,100000000'],
            'services' => ['required', 'array', 'max:'.count(EventBooking::SERVICES)],
            'services.*' => ['required', 'distinct', Rule::in(array_keys(EventBooking::SERVICES))],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_phone' => ['required', 'string', 'regex:/\A\+?[1-9][0-9]{7,14}\z/'],
            'alternate_phone' => ['nullable', 'string', 'regex:/\A\+?[1-9][0-9]{7,14}\z/'],
            'contact_address' => ['nullable', 'string', 'max:400'],
            'contact_email' => ['nullable', 'email:rfc', 'max:190'],
            'request_notes' => ['nullable', 'string', 'max:2000'],
        ], ['services.required' => 'Select at least one service.']);

        $booking = EventBooking::firstOrCreate([
            'brand_id' => $request->attributes->get(Brand::class)->id,
            'client_id' => strtolower($data['client_id']),
        ], array_diff_key($data, ['client_id' => true]));

        return response()->json(['reference' => $booking->public_id], $booking->wasRecentlyCreated ? 201 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
