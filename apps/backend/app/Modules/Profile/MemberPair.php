<?php

namespace App\Modules\Profile;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class MemberPair
{
    public function approved(int $memberId, int $brandId): Profile
    {
        return Profile::query()->where('brand_id', $brandId)->where('user_id', $memberId)
            ->where('status', 'approved')->firstOrFail();
    }

    public function lock(User $viewer, int $other): void
    {
        abort_if((int) $viewer->id === $other, 404);
        $ids = [(int) $viewer->id, $other];
        sort($ids);
        foreach ($ids as $id) {
            User::query()->where('brand_id', $viewer->brand_id)->lockForUpdate()->findOrFail($id);
        }
    }

    public function allowed(User $viewer, int $other, bool $requireVisible = false): Profile
    {
        $owner = $viewer->profile()->first();
        abort_unless($owner?->status === 'approved', 403);
        $peer = $this->approved($other, $viewer->brand_id);
        abort_if($requireVisible && (! $peer->discoverable || ! $owner->discoverable), 404);

        $isBlocked = DB::table('blocked_users')->where(function ($query) use ($viewer, $other) {
            $query->where('blocker_id', $viewer->id)->where('blocked_id', $other);
        })->orWhere(function ($query) use ($viewer, $other) {
            $query->where('blocker_id', $other)->where('blocked_id', $viewer->id);
        })->exists();
        abort_if($isBlocked, 404);

        return $peer;
    }
}
