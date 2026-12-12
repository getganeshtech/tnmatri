<?php

namespace App\Filament\Pages;

use App\Modules\Boost\BoostCatalog;

class BoosterPackage extends PlanPackage
{
    protected static ?string $title = 'Booster Package';

    public function packages(): array
    {
        return BoostCatalog::packages(\Filament\Facades\Filament::auth()->user()->brand_id);
    }

    public function isBooster(): bool
    {
        return true;
    }
}
