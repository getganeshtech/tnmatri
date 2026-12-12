<?php

namespace App\Filament\Resources\ReportResource\Pages;

use App\Filament\Resources\ReportResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

class ReviewReports extends ListRecords
{
    protected static string $resource = ReportResource::class;

    protected static ?string $title = 'Safety Reports';

    public function getHeader(): ?View
    {
        return view('filament.resources.reports.header');
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'safety-reports-page'];
    }
}
