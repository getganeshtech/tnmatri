<?php

namespace App\Modules\Matchmaking;

use App\Modules\Profile\Profile;
use App\Modules\Search\ProfileDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class Matches
{
    public function index(Request $request, ProfileDiscovery $discovery, PreferenceScore $scoring, PoruthamMatches $porutham): JsonResponse
    {
        $options = $request->validate(['mode' => ['nullable', Rule::in(['daily', 'mutual', 'porutham'])]]);
        $user = $request->user();
        $viewer = $user->profile;
        abort_unless($viewer?->status === 'approved', 403);

        $mode = $options['mode'] ?? 'daily';
        if ($mode === 'porutham') {
            return response()->json($porutham->forProfile($viewer))->header('Cache-Control', 'no-store');
        }
        $day = now()->toDateString();
        $gender = $scoring->targetGender($viewer);
        $matches = $discovery->visibleTo($user)
            ->when($gender, fn ($query) => $query->where('gender', $gender))
            ->latest('id')->limit(250)->get()
            ->map(function (Profile $candidate) use ($viewer, $discovery, $scoring, $day) {
                return [
                    'profile' => $discovery->card($candidate),
                    'match' => $scoring->compare($viewer, $candidate),
                    'tie' => hash('sha256', $day.':'.$viewer->public_id.':'.$candidate->public_id),
                ];
            })
            ->filter(fn (array $entry) => $mode === 'mutual' ? $entry['match']['mutual'] : $entry['match']['score'] > 0)
            ->sortBy([['match.score', 'desc'], ['match.coverage', 'desc'], ['tie', 'asc']])
            ->take(12)->values()->map(fn (array $entry) => ['profile' => $entry['profile'], 'match' => $entry['match']]);

        return response()->json(['data' => $matches])->header('Cache-Control', 'no-store');
    }
}
