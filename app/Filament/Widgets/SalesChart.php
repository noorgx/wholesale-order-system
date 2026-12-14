<?php

namespace App\Filament\Widgets;

use App\Application\Reports\ReportService;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class SalesChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Net sales per day, last 90 days';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('reports.view');
    }

    protected function getData(): array
    {
        $today = CarbonImmutable::today();
        $rows = collect(app(ReportService::class)->salesByDay($today->subDays(89), $today))->keyBy('day');
        $labels = [];
        $values = [];
        for ($d = $today->subDays(89); $d->lte($today); $d = $d->addDay()) {
            $labels[] = $d->format('d M');
            $values[] = round(($rows[$d->toDateString()]['net_cents'] ?? 0) / 100, 2);
        }

        return ['datasets' => [['label' => 'Net sales', 'data' => $values, 'fill' => true, 'tension' => 0.3]], 'labels' => $labels];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
