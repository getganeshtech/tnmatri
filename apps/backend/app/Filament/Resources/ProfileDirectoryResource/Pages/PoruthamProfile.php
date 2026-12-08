<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Modules\Matchmaking\PoruthamMatches;

class PoruthamProfile extends ViewProfile
{
    protected string $view = 'filament.profile-porutham';

    public function getHeading(): string
    {
        return '10 Porutham matches';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $profile = $this->getRecord();
        $matches = app(PoruthamMatches::class)->forProfile($profile);

        return [
            'profile' => $profile,
            'ready' => $matches['ready'],
            'recommendations' => $matches['data'],
            'ai_summary' => $matches['ai_summary'] ?? null,
        ];
    }
}
