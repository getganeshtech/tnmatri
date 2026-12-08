<?php

namespace App\Modules\Matchmaking;

use App\Modules\Profile\Profile;
use App\Modules\Search\ProfileDiscovery;

class PoruthamMatches
{
    public function __construct(
        private Porutham $porutham,
        private ProfileDiscovery $discovery,
        private PreferenceScore $preferences,
        private PoruthamRanking $ranking,
    ) {}

    public function forProfile(Profile $viewer): array
    {
        $viewerChart = $this->porutham->chart($viewer);
        if ($viewer->status !== 'approved' || ! $viewer->discoverable || ! $viewerChart) {
            return ['ready' => false, 'data' => []];
        }

        $matches = $this->discovery->visibleTo($viewer->user)
            ->where('gender', $this->preferences->targetGender($viewer))->latest('id')->limit(250)->get()
            ->map(function (Profile $candidate) use ($viewer, $viewerChart): ?array {
                $candidateChart = $this->porutham->chart($candidate);
                if (! $candidateChart) {
                    return null;
                }

                [$bride, $groom] = $viewer->gender === 'woman'
                    ? [$viewerChart, $candidateChart] : [$candidateChart, $viewerChart];

                return [
                    'profile' => $this->discovery->card($candidate),
                    'match' => $this->preferences->compare($viewer, $candidate),
                    'porutham' => $this->porutham->compare($bride, $groom),
                ];
            })->filter()->sortBy([
                ['porutham.matched', 'desc'], ['porutham.partial', 'desc'], ['match.score', 'desc'], ['profile.id', 'asc'],
            ])->take(12)->values();

        $ranked = $this->ranking->rerank($matches->all());

        return ['ready' => true, 'data' => $ranked ?? $matches->all(), 'ai_summary' => $ranked === null ? null :
            'AI-assisted ordering for the top suggestions uses preference fit, coverage and Porutham counts.'];
    }
}
