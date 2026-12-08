<?php

namespace App\Modules\Notification;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Inbox
{
    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('notifications')->where('user_id', $request->user()->id);

        return response()->json([
            'unread' => (clone $rows)->whereNull('read_at')->count(),
            'data' => $rows->latest('id')->limit(100)->get(['public_id', 'kind', 'read_at', 'created_at']),
        ])->header('Cache-Control', 'no-store');
    }

    public function readAll(Request $request): Response
    {
        DB::table('notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function record(int $member, string $kind, string $subject): void
    {
        DB::table('notifications')->upsert([
            'user_id' => $member, 'kind' => $kind, 'subject' => $subject, 'public_id' => Str::ulid()->toString(), 'created_at' => now(),
        ], ['user_id', 'kind', 'subject'], ['user_id']);
    }
}
