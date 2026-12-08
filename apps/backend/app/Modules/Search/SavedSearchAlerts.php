<?php

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Notification\Inbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SavedSearchAlerts
{
    public function deliver(DiscoveryFilters $filters, ProfileDiscovery $discovery, Inbox $inbox): void
    {
        DB::table('saved_searches')->whereNotNull('alerts_since')->select('id')->chunkById(100, function ($searches) use ($filters, $discovery, $inbox): void {
            foreach ($searches as $search) {
                DB::transaction(function () use ($search, $filters, $discovery, $inbox): void {
                    $current = DB::table('saved_searches')->whereNotNull('alerts_since')->lockForUpdate()->find($search->id);
                    if (! $current) {
                        return;
                    }
                    $member = User::query()->whereHas('profile', fn ($query) => $query->where('status', 'approved'))->find($current->user_id);
                    if (! $member || ! DB::table('brands')->where('id', $member->brand_id)->where('active', true)->exists()) {
                        return;
                    }
                    $criteria = json_decode($current->filters, true, flags: JSON_THROW_ON_ERROR);
                    $ids = $filters->apply($discovery->visibleTo($member), $criteria)
                        ->where('profiles.discoverable_since', '>=', $current->alerts_since)
                        ->whereNotIn('profiles.id', DB::table('saved_search_alert_matches')
                            ->where('saved_search_id', $current->id)->select('profile_id'))
                        ->orderBy('profiles.discoverable_since')->orderBy('profiles.id')->limit(50)->pluck('profiles.id');
                    if ($ids->isEmpty()) {
                        return;
                    }
                    DB::table('saved_search_alert_matches')->insert($ids->map(fn ($id) => [
                        'saved_search_id' => $current->id, 'profile_id' => $id,
                    ])->all());
                    $inbox->record($member->id, 'saved_search_matches', Str::ulid()->toString());
                }, 3);
            }
        });
    }
}
