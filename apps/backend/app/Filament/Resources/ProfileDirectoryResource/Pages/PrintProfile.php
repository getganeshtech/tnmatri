<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Modules\Profile\Biodata;

class PrintProfile extends ViewProfile
{
    protected string $view = 'filament.profile-print';

    public function getLayout(): string
    {
        return 'filament-panels::components.layout.base';
    }

    public function getTitle(): string
    {
        return 'Print '.$this->getRecord()->profile_code;
    }

    protected function getViewData(): array
    {
        return app(Biodata::class)->details($this->getRecord()) + ['copyLabel' => 'Matrimony Staff · Internal staff copy'];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
