<?php

namespace App\Filament\Widgets;

use App\Services\Dashboard;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/** « Duels par jour » : les quatorze derniers jours complets, de J-14 à hier. */
class DuelsPerDayChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public function getHeading(): string|Htmlable|null
    {
        return __('admin.dashboard.duels_per_day');
    }

    public function getDescription(): string|Htmlable|null
    {
        $duels = array_column(app(Dashboard::class)->activity()['days'], 'duels');

        return __('admin.dashboard.duels_per_day_help', ['max' => number_format(max($duels), 0, ',', ' ')]);
    }

    protected function getData(): array
    {
        $days = app(Dashboard::class)->activity()['days'];

        return [
            'datasets' => [['label' => __('admin.dashboard.duels'), 'data' => array_column($days, 'duels')]],
            'labels' => array_map(fn (array $day): string => Carbon::parse($day['day'])->format('d/m'), $days),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
