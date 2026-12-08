<?php

namespace App\Filament\Widgets;

use App\Filament\StaffUser;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Database\Query\Builder;

abstract class OperationsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '235px';

    protected const ROLES = [];

    public static function canView(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows(...static::ROLES);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        abort_unless(static::canView(), 403);
        $selected = $this->pageFilters['period'] ?? null;
        $days = match ($selected) {
            7, '7' => 7, 90, '90' => 90, default => 30
        };
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $start = $today->subDays($days - 1);
        $dates = array_map(fn (int $offset) => $start->addDays($offset), range(0, $days - 1));
        $datasets = [];
        foreach ($this->series((int) Filament::auth()->user()->brand_id) as [$label, $query, $column, $color, $sumMinor]) {
            // The range uses UTC storage, while the chart buckets use the IST calendar day.
            $day = match ($query->getConnection()->getDriverName()) {
                'sqlite' => "date($column, '+330 minutes')",
                'pgsql' => "($column + INTERVAL '330 minutes')::date",
                default => "DATE(DATE_ADD($column, INTERVAL 330 MINUTE))",
            };
            $points = $query->where($column, '>=', $start->utc())->where($column, '<', $today->addDay()->utc())
                ->selectRaw($day.' AS activity_day, '.($sumMinor ? 'SUM(amount_minor)' : 'COUNT(*)').' AS total')
                ->groupByRaw($day)->pluck('total', 'activity_day');
            $datasets[] = [
                'label' => $label, 'backgroundColor' => $color,
                'data' => array_map(function (CarbonImmutable $date) use ($points, $sumMinor) {
                    $total = (int) ($points[$date->toDateString()] ?? 0);

                    return $sumMinor ? $total / 100 : $total;
                }, $dates),
            ];
        }

        return ['labels' => array_map(fn (CarbonImmutable $date) => $date->format('d M'), $dates), 'datasets' => $datasets];
    }

    /** @return array<array{string, Builder, string, string, bool}> */
    abstract protected function series(int $brand): array;
}
