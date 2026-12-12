<?php

namespace App\Modules\Interest;

use App\Models\User;
use App\Modules\Notification\Inbox;
use App\Modules\Profile\MemberPair;
use App\Modules\Subscription\Entitlements;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use stdClass;

class Interests
{
    public function index(Request $request, ProfileDiscovery $discovery): JsonResponse
    {
        $user = $request->user();
        if ($request->boolean('summary')) {
            $total = $user->profile?->status === 'approved'
                ? $this->visible($user, $discovery)->where('interests.recipient_id', $user->id)
                    ->whereIn('interests.status', ['pending', 'accepted'])->count()
                : 0;

            return response()->json(['total' => $total])->header('Cache-Control', 'no-store');
        }
        abort_unless($user->profile?->status === 'approved', 403);
        $interests = $this->visible($user, $discovery)
            ->leftJoin('conversations', 'conversations.interest_id', '=', 'interests.id')
            ->select('interests.*', 'conversations.public_id as conversation')
            ->latest('interests.updated_at')->orderByDesc('interests.id')->limit(100)->get();
        $peers = $discovery->peers($user)->whereIn('user_id', $interests->map(fn ($row) => $this->peerId($row, $user)))
            ->get()->keyBy('user_id');

        return response()->json(['data' => $interests->filter(fn ($row) => $peers->has($this->peerId($row, $user)))
            ->map(fn ($row) => [
                'id' => $row->public_id,
                'direction' => (int) $row->sender_id === (int) $user->id ? 'sent' : 'received',
                'status' => $row->status,
                'conversation' => $row->conversation,
                'profile' => $discovery->card($peers->get($this->peerId($row, $user))),
            ])->values()])->header('Cache-Control', 'no-store');
    }

    public function send(Request $request, ProfileDiscovery $discovery, MemberPair $pair, Entitlements $entitlements): JsonResponse
    {
        $data = $request->validate(['profile_id' => ['required', 'ulid']]);
        $user = $request->user();
        abort_unless($entitlements->membership($user->id), 409, 'Messaging is available to paid members. Upgrade your plan to send an interest.');
        $target = $discovery->visibleTo($user)->where('public_id', $data['profile_id'])->firstOrFail();

        [$interest, $created] = DB::transaction(function () use ($user, $target, $pair) {
            $pair->lock($user, $target->user_id);
            $pair->allowed($user, $target->user_id, requireVisible: true);
            $keys = [
                'pair_low' => min($user->id, $target->user_id),
                'pair_high' => max($user->id, $target->user_id),
            ];
            $existing = DB::table('interests')->where($keys)->first();
            if ($existing && (int) $existing->sender_id === (int) $user->id && $existing->status === 'pending') {
                return [$existing->public_id, false];
            }
            abort_if($existing, 409, 'An interest already exists between these profiles.');

            $id = Str::ulid()->toString();
            DB::table('interests')->insert($keys + [
                'public_id' => $id,
                'brand_id' => $user->brand_id,
                'sender_id' => $user->id,
                'recipient_id' => $target->user_id,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            app(Inbox::class)->record($target->user_id, 'interest_received', $id);

            return [$id, true];
        }, 3);

        return response()->json(['id' => $interest, 'status' => 'pending'], $created ? 201 : 200);
    }

    public function decide(Request $request, string $interest, MemberPair $pair, Entitlements $entitlements): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['accepted', 'declined', 'withdrawn'])]]);
        $user = $request->user();
        if ($data['decision'] === 'accepted') {
            abort_unless($entitlements->membership($user->id), 409, 'Accepting an interest and opening a conversation requires a paid membership.');
        }
        $related = $this->involving($user)->where('public_id', $interest)->first();
        abort_unless($related, 404);

        $conversation = DB::transaction(function () use ($related, $user, $pair, $data) {
            $peer = $this->peerId($related, $user);
            $pair->lock($user, $peer);
            $pair->allowed($user, $peer);
            $current = DB::table('interests')->lockForUpdate()->find($related->id);
            abort_unless($current, 404);
            $decision = $data['decision'];
            $sender = (int) $current->sender_id === (int) $user->id;
            abort_unless($sender === ($decision === 'withdrawn'), 403);

            if ($current->status === $decision) {
                return DB::table('conversations')->where('interest_id', $current->id)->value('public_id');
            }
            abort_unless($current->status === 'pending', 409, 'This interest has already been resolved.');
            DB::table('interests')->where('id', $current->id)->update(['status' => $decision, 'updated_at' => now()]);
            if ($decision !== 'accepted') {
                return null;
            }

            $publicId = Str::ulid()->toString();
            $conversationId = DB::table('conversations')->insertGetId([
                'public_id' => $publicId, 'interest_id' => $current->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('conversation_members')->insert([
                ['conversation_id' => $conversationId, 'user_id' => $current->sender_id],
                ['conversation_id' => $conversationId, 'user_id' => $current->recipient_id],
            ]);
            app(Inbox::class)->record($current->sender_id, 'interest_accepted', $current->public_id);

            return $publicId;
        }, 3);

        return response()->json(['status' => $data['decision'], 'conversation' => $conversation]);
    }

    public function visible(User $user, ProfileDiscovery $discovery): Builder
    {
        $peers = $discovery->peers($user)->select('user_id')->toBase();

        return DB::table('interests')->where('interests.brand_id', $user->brand_id)
            ->where(function (Builder $query) use ($user, $peers) {
                $query->where(fn (Builder $sent) => $sent->where('interests.sender_id', $user->id)->whereIn('interests.recipient_id', $peers))
                    ->orWhere(fn (Builder $received) => $received->where('interests.recipient_id', $user->id)->whereIn('interests.sender_id', $peers));
            });
    }

    public function peerId(stdClass $row, User $user): int
    {
        return (int) ((int) $row->sender_id === (int) $user->id ? $row->recipient_id : $row->sender_id);
    }

    private function involving(User $user): Builder
    {
        return DB::table('interests')->where('brand_id', $user->brand_id)
            ->where(fn (Builder $query) => $query->where('sender_id', $user->id)->orWhere('recipient_id', $user->id));
    }
}
