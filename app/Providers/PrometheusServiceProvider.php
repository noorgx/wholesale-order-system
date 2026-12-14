<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Spatie\Prometheus\Collectors\Horizon\CurrentMasterSupervisorCollector;
use Spatie\Prometheus\Collectors\Horizon\CurrentProcessesPerQueueCollector;
use Spatie\Prometheus\Collectors\Horizon\CurrentWorkloadCollector;
use Spatie\Prometheus\Collectors\Horizon\FailedRecentJobsCollector;
use Spatie\Prometheus\Collectors\Horizon\HorizonStatusCollector;
use Spatie\Prometheus\Collectors\Horizon\JobsPerMinuteCollector;
use Spatie\Prometheus\Collectors\Horizon\RecentJobsCollector;
use Spatie\Prometheus\Collectors\Queue\QueueDelayedJobsCollector;
use Spatie\Prometheus\Collectors\Queue\QueueOldestPendingJobCollector;
use Spatie\Prometheus\Collectors\Queue\QueuePendingJobsCollector;
use Spatie\Prometheus\Collectors\Queue\QueueReservedJobsCollector;
use Spatie\Prometheus\Collectors\Queue\QueueSizeCollector;
use Spatie\Prometheus\Facades\Prometheus;

class PrometheusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Business gauges, read at scrape time (cheap indexed counts). Scraped at /prometheus from allowed IPs only.
        Prometheus::addGauge('orders_by_status')
            ->helpText('Orders per status')
            ->label('status')
            ->value(fn () => DB::table('orders')->groupBy('status')->selectRaw('COUNT(*) AS n, status')->get()
                ->map(fn ($r) => [(int) $r->n, [$r->status]])->all());

        Prometheus::addGauge('outbox_undispatched')
            ->helpText('Outbox messages not yet relayed (should stay near 0)')
            ->value(fn () => DB::table('outbox_messages')->whereNull('dispatched_at')->count());

        Prometheus::addGauge('webhook_deliveries_dead')
            ->helpText('Webhook deliveries that ran out of retries')
            ->value(fn () => DB::table('webhook_deliveries')->where('status', 'dead')->count());

        Prometheus::addGauge('stock_levels_below_reorder')
            ->helpText('Stock rows at or below their reorder point')
            ->value(fn () => DB::table('stock_levels')->whereRaw('on_hand - reserved <= reorder_point')->count());

        $this->registerHorizonCollectors();
        $this->registerQueueCollectors(['default', 'outbox', 'webhooks', 'documents', 'mail']);
    }

    public function registerHorizonCollectors(): self
    {
        Prometheus::registerCollectorClasses([
            CurrentMasterSupervisorCollector::class,
            CurrentProcessesPerQueueCollector::class,
            CurrentWorkloadCollector::class,
            FailedRecentJobsCollector::class,
            HorizonStatusCollector::class,
            JobsPerMinuteCollector::class,
            RecentJobsCollector::class,
        ]);

        return $this;
    }

    /** @param list<string> $queues */
    public function registerQueueCollectors(array $queues = [], ?string $connection = null): self
    {
        Prometheus::registerCollectorClasses([
            QueueSizeCollector::class,
            QueuePendingJobsCollector::class,
            QueueDelayedJobsCollector::class,
            QueueReservedJobsCollector::class,
            QueueOldestPendingJobCollector::class,
        ], compact('connection', 'queues'));

        return $this;
    }
}
