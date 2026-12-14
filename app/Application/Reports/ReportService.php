<?php

declare(strict_types=1);

namespace App\Application\Reports;

use App\Domain\Ordering\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Read-only reports for the admin dashboard and the API. Cache-aside with
 * stale-while-revalidate (Cache::flexible, which also locks the refresh so a
 * burst of requests runs the query once). Keys carry ReportCache::version().
 */
final class ReportService
{
    /** @return array<int, array{day: string, orders: int, net_cents: int}> */
    public function salesByDay(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->cached('sales_by_day', [$from->toDateString(), $to->toDateString()], fn () => DB::table('orders')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$from->startOfDay(), $to->endOfDay()])
            ->groupByRaw('DATE(placed_at)')
            ->orderByRaw('DATE(placed_at)')
            ->selectRaw('DATE(placed_at) AS day, COUNT(*) AS orders, SUM(subtotal_cents) AS net_cents')
            ->get()
            ->map(fn ($r) => ['day' => (string) $r->day, 'orders' => (int) $r->orders, 'net_cents' => (int) $r->net_cents])
            ->values()
            ->all());
    }

    /** @return array<int, array{sku: string, name: string, qty: int, net_cents: int}> */
    public function topProducts(CarbonImmutable $from, CarbonImmutable $to, int $limit = 10): array
    {
        return $this->cached('top_products', [$from->toDateString(), $to->toDateString(), $limit], fn () => DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('orders.placed_at', [$from->startOfDay(), $to->endOfDay()])
            ->groupBy('order_lines.product_id', 'order_lines.sku', 'order_lines.name')
            ->orderByDesc('net_cents')
            ->limit($limit)
            ->selectRaw('order_lines.sku, order_lines.name, SUM(order_lines.qty) AS qty, SUM(order_lines.net_cents) AS net_cents')
            ->get()
            ->map(fn ($r) => ['sku' => (string) $r->sku, 'name' => (string) $r->name, 'qty' => (int) $r->qty, 'net_cents' => (int) $r->net_cents])
            ->values()
            ->all());
    }

    /** @return array<int, array{sku: string, name: string, warehouse: string, on_hand: int, reserved: int, available: int, reorder_point: int}> */
    public function lowStock(int $limit = 50): array
    {
        return $this->cached('low_stock', [$limit], fn () => DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->whereNull('products.deleted_at')
            ->whereRaw('stock_levels.on_hand - stock_levels.reserved <= stock_levels.reorder_point')
            ->orderByRaw('stock_levels.on_hand - stock_levels.reserved - stock_levels.reorder_point')
            ->orderBy('products.sku')->orderBy('warehouses.code')
            ->limit($limit)
            ->select(['products.sku', 'products.name', 'warehouses.code as warehouse', 'stock_levels.on_hand', 'stock_levels.reserved', 'stock_levels.reorder_point'])
            ->get()
            ->map(fn ($r) => ['sku' => (string) $r->sku, 'name' => (string) $r->name, 'warehouse' => (string) $r->warehouse, 'on_hand' => (int) $r->on_hand, 'reserved' => (int) $r->reserved, 'available' => (int) $r->on_hand - (int) $r->reserved, 'reorder_point' => (int) $r->reorder_point])
            ->values()
            ->all(), short: true);
    }

    /**
     * Open receivables by days past due.
     *
     * @return array{current: int, d1_30: int, d31_60: int, d61_plus: int}
     */
    public function receivablesAging(CarbonImmutable $today): array
    {
        return $this->cached('ar_aging', [$today->toDateString()], function () use ($today) {
            $r = DB::table('invoices')->where('status', 'issued')->selectRaw(
                'COALESCE(SUM(CASE WHEN due_on >= ? THEN total_cents END), 0) AS current_due,
                 COALESCE(SUM(CASE WHEN due_on < ? AND due_on >= ? THEN total_cents END), 0) AS d1_30,
                 COALESCE(SUM(CASE WHEN due_on < ? AND due_on >= ? THEN total_cents END), 0) AS d31_60,
                 COALESCE(SUM(CASE WHEN due_on < ? THEN total_cents END), 0) AS d61_plus',
                [$today->toDateString(), $today->toDateString(), $today->subDays(30)->toDateString(), $today->subDays(30)->toDateString(), $today->subDays(60)->toDateString(), $today->subDays(60)->toDateString()],
            )->first();

            return ['current' => (int) $r->current_due, 'd1_30' => (int) $r->d1_30, 'd31_60' => (int) $r->d31_60, 'd61_plus' => (int) $r->d61_plus];
        });
    }

    /** @return array<string, int> order count per status */
    public function statusCounts(): array
    {
        return $this->cached('status_counts', [], fn () => DB::table('orders')
            ->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all(), short: true);
    }

    /**
     * @template T
     *
     * @param  list<scalar>  $params
     * @param  callable(): T  $query
     * @return T
     */
    private function cached(string $name, array $params, callable $query, bool $short = false): mixed
    {
        $key = sprintf('reports:v%d:%s:%s', ReportCache::version(), $name, md5(implode('|', $params)));
        [$fresh, $stale] = config('wholesale.report_ttl');

        return Cache::flexible($key, $short ? [min(15, $fresh), min(60, $stale)] : [$fresh, $stale], $query);
    }
}
