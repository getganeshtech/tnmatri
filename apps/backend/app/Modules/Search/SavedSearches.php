<?php

namespace App\Modules\Search;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SavedSearches
{
    public function index(Request $request): JsonResponse
    {
        $items = DB::table('saved_searches')->where('user_id', $request->user()->id)->latest('updated_at')->orderByDesc('id')
            ->get(['public_id', 'label', 'filters', 'alerts_since'])->map(fn ($row) => [
                'id' => $row->public_id, 'label' => $row->label, 'filters' => json_decode($row->filters, true, flags: JSON_THROW_ON_ERROR),
                'alerts' => $row->alerts_since !== null,
            ]);

        return response()->json(['data' => $items])->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, DiscoveryFilters $filters): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->profile?->status === 'approved', 403);
        $input = $request->validate(['label' => ['required', 'string', 'max:70']] + $filters->rules());
        $label = $input['label'];
        unset($input['label']);
        $input = array_filter($input, fn ($value) => filled($value));
        abort_if(! $input, 422, 'Enter at least one filter to save this search.');

        $id = DB::transaction(function () use ($viewer, $label, $input) {
            User::whereKey($viewer->id)->lockForUpdate()->firstOrFail();
            $searches = DB::table('saved_searches')->where('user_id', $viewer->id);
            $existing = (clone $searches)->where('label', $label)->lockForUpdate()->first();
            $encoded = json_encode($input, JSON_THROW_ON_ERROR);
            if ($existing) {
                if ($encoded !== $existing->filters) {
                    DB::table('saved_searches')->where('id', $existing->id)->update([
                        'filters' => $encoded, 'updated_at' => now(),
                        'alerts_since' => $existing->alerts_since ? now() : null,
                    ]);
                    DB::table('saved_search_alert_matches')->where('saved_search_id', $existing->id)->delete();
                }

                return $existing->public_id;
            }
            abort_if($searches->count() >= 20, 409, 'Remove a saved search before adding another.');
            $id = Str::ulid()->toString();
            DB::table('saved_searches')->insert([
                'user_id' => $viewer->id, 'public_id' => $id, 'label' => $label, 'filters' => $encoded,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        }, 3);

        return response()->json(['id' => $id, 'label' => $label]);
    }

    public function alerts(Request $request, string $search): Response
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        DB::transaction(function () use ($user, $search, $enabled): void {
            $query = DB::table('saved_searches')->where('user_id', $user->id)->where('public_id', $search);
            $current = (clone $query)->lockForUpdate()->first();
            abort_unless($current, 404);
            $query->update(['alerts_since' => $enabled ? ($current->alerts_since ?? now()) : null]);
            if (! $enabled) {
                DB::table('saved_search_alert_matches')->where('saved_search_id', $current->id)->delete();
            }
        }, 3);

        return response()->noContent();
    }

    public function remove(Request $request, string $search): Response
    {
        DB::table('saved_searches')->where('user_id', $request->user()->id)->where('public_id', $search)->delete();

        return response()->noContent();
    }
}
