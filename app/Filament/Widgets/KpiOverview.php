<?php

namespace App\Filament\Widgets;

use App\Application\Reports\ReportService;
use App\Domain\Ordering\OrderStatus;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class KpiOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('reports.view');
    }

    protected function getStats(): array
    {
        $reports = app(ReportService::class);
        $today = CarbonImmutable::today();
        $days = $reports->salesByDay($today->subDays(29), $today);
        $prev = $reports->salesByDay($today->subDays(59), $today->subDays(30));
        $net = array_sum(array_column($days, 'net_cents'));
        $prevNet = array_sum(array_column($prev, 'net_cents'));
        $ar = $reports->receivablesAging($today);
        $counts = $reports->statusCounts();
        $change = $prevNet > 0 ? round(($net - $prevNet) / $prevNet * 100, 1) : null;

        return [
            Stat::make('Net sales, 30 days', Format::money($net))
                ->description($change === null ? 'no prior period' : ($change >= 0 ? '+' : '').$change.'% vs previous 30 days')
                ->color($change !== null && $change < 0 ? 'danger' : 'success')
                ->chart(array_map(fn ($c) => $c / 100, array_column($days, 'net_cents'))),
            Stat::make('Orders, 30 days', (string) array_sum(array_column($days, 'orders'))),
            Stat::make('Waiting for approval', (string) ($counts[OrderStatus::PendingApproval->value] ?? 0))
                ->color(($counts[OrderStatus::PendingApproval->value] ?? 0) > 0 ? 'warning' : 'gray'),
            Stat::make('Overdue receivables', Format::money($ar['d1_30'] + $ar['d31_60'] + $ar['d61_plus']))
                ->description(Format::money($ar['d61_plus']).' over 60 days')->color('danger'),
        ];
    }
}
