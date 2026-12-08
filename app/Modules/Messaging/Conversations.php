<?php

namespace App\Modules\Messaging;

use App\Models\User;
use App\Modules\Interest\Interests;
use App\Modules\Profile\MemberPair;
use App\Modules\Search\ProfileDiscovery;
use App\Modules\Subscription\Entitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

class Conversations
{
    public function index(Request $request, Interests $interests, ProfileDiscovery $discovery): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $rows = $interests->visible($user, $discovery)
            ->join('conversations', 'conversations.interest_id', '=', 'interests.id')
            ->join('conversation_members', 'conversation_members.conversation_id', '=', 'conversations.id')
            ->where('conversation_members.user_id', $user->id)->where('interests.status', 'accepted')
            ->select('interests.sender_id', 'interests.recipient_id', 'conversations.public_id', 'conversations.updated_at')
            ->selectSub(DB::table('messages')->selectRaw('count(*)')
                ->whereColumn('messages.conversation_id', 'conversations.id')
                ->whereColumn('messages.id', '>', 'conversation_members.last_read_id')->where('messages.sender_id', '!=', $user->id), 'unread')
            ->latest('conversations.updated_at')->orderByDesc('conversations.id')->limit(100)->get();
        $peers = $discovery->peers($user)->whereIn('user_id', $rows->map(fn ($row) => $interests->peerId($row, $user)))
            ->get()->keyBy('user_id');

        return response()->json(['data' => $rows->filter(fn ($row) => $peers->has($interests->peerId($row, $user)))
            ->map(fn ($row) => [
                'id' => $row->public_id,
                'profile' => $discovery->card($peers->get($interests->peerId($row, $user))),
                'unread' => (int) $row->unread,
                'updated_at' => $row->updated_at,
            ])->values()])->header('Cache-Control', 'no-store');
    }

    public function messages(Request $request, string $conversation, MemberPair $pair, ProfileDiscovery $discovery): JsonResponse
    {
        $data = $request->validate(['before' => ['sometimes', 'integer', 'min:1']]);
        $user = $request->user();
        $thread = $this->thread($conversation, $user);
        $peer = $pair->allowed($user, (int) $thread->other_id);
        $messages = DB::table('messages')->where('conversation_id', $thread->id)
            ->when(isset($data['before']), fn (Builder $query) => $query->where('id', '<', $data['before']))
            ->orderByDesc('id')->limit(51)->get();

        $page = $messages->take(50);

        return response()->json([
            'profile' => $discovery->card($peer),
            'messages' => $page->reverse()->values()->map(fn ($row) => $this->message($row, $user)),
            'before' => $messages->count() > 50 ? $page->last()->id : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function send(Request $request, string $conversation, MemberPair $pair, Entitlements $entitlements): JsonResponse
    {
        $data = $request->validate(['client_id' => ['required', 'uuid'], 'body' => ['required', 'string', 'max:2000']]);
        $user = $request->user();
        abort_unless($entitlements->membership($user->id), 409, 'Messaging is available to paid members. Upgrade your plan to send messages.');
        $thread = $this->thread($conversation, $user);
        [$message, $created] = DB::transaction(function () use ($pair, $user, $thread, $data) {
            $pair->lock($user, (int) $thread->other_id);
            $pair->allowed($user, (int) $thread->other_id);
            $keys = ['conversation_id' => $thread->id, 'sender_id' => $user->id, 'client_id' => strtolower($data['client_id'])];
            $existing = DB::table('messages')->where($keys)->first();
            if ($existing) {
                abort_unless(Crypt::decryptString($existing->body) === $data['body'], 409, 'This message ID already has different content.');

                return [$existing, false];
            }

            $id = DB::table('messages')->insertGetId($keys + [
                'body' => Crypt::encryptString($data['body']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('conversations')->where('id', $thread->id)->update(['updated_at' => now()]);

            return [DB::table('messages')->find($id), true];
        }, 3);

        return response()->json($this->message($message, $user), $created ? 201 : 200);
    }

    public function read(Request $request, string $conversation, MemberPair $pair): Response
    {
        $data = $request->validate(['through' => ['required', 'integer', 'min:1']]);
        $user = $request->user();
        $thread = $this->thread($conversation, $user);
        DB::transaction(function () use ($pair, $user, $thread, $data) {
            $pair->lock($user, (int) $thread->other_id);
            $pair->allowed($user, (int) $thread->other_id);
            abort_unless(DB::table('messages')->where('conversation_id', $thread->id)->where('id', $data['through'])->exists(), 404);
            DB::table('conversation_members')->where('conversation_id', $thread->id)->where('user_id', $user->id)
                ->where('last_read_id', '<', $data['through'])->update(['last_read_id' => $data['through']]);
        }, 3);

        return response()->noContent();
    }

    private function thread(string $publicId, User $user): stdClass
    {
        $row = DB::table('conversations')
            ->join('interests', 'interests.id', '=', 'conversations.interest_id')
            ->join('conversation_members as viewer', 'viewer.conversation_id', '=', 'conversations.id')
            ->join('conversation_members as peer', 'peer.conversation_id', '=', 'conversations.id')
            ->where('conversations.public_id', $publicId)
            ->where('viewer.user_id', $user->id)->where('peer.user_id', '!=', $user->id)
            ->where('interests.brand_id', $user->brand_id)->where('interests.status', 'accepted')
            ->first(['conversations.id', 'peer.user_id as other_id']);
        abort_unless($row, 404);

        return $row;
    }

    private function message(stdClass $row, User $viewer): array
    {
        return [
            'id' => (int) $row->id,
            'mine' => (int) $row->sender_id === (int) $viewer->id,
            'body' => Crypt::decryptString($row->body),
            'created_at' => $row->created_at,
        ];
    }
}
