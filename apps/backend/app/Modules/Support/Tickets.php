<?php

namespace App\Modules\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Tickets
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tickets = Ticket::query()->where('user_id', $user->id)->where('brand_id', $user->brand_id)
            ->latest('id')->limit(50)->get();

        return response()->json(['data' => $tickets])->header('Cache-Control', 'no-store');
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'topic' => ['required', Rule::in(['account', 'billing', 'safety', 'general'])],
            'subject' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:3000'],
        ]);
        $user = $request->user();
        $ticket = Ticket::create($data + ['public_id' => Str::ulid()->toString(), 'brand_id' => $user->brand_id, 'user_id' => $user->id]);

        return response()->json($ticket, 201)->header('Cache-Control', 'no-store');
    }
}
