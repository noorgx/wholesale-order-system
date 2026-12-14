<?php

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Ordering\TransitionOrder;
use App\Application\Reports\ReportCache;
use App\Application\Reports\ReportService;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('invoices');
    $this->w = world();
    $this->place = fn (array $lines) => app(PlaceOrder::class)->handle(new PlaceOrderData(
        $this->w->customer->id, $this->w->buyer->id,
        collect($lines)->map(fn ($q, $s) => new PlaceOrderLine($s, $q))->values()->all(),
    ));
});

it('sums net sales per day and ranks products, without cancelled orders', function () {
    ($this->place)(['BOLT-1' => 10]);           // 9 500
    ($this->place)(['GLOVE-1' => 2]);           // 3 800
    $cancelled = ($this->place)(['TAPE-1' => 1]);
    app(TransitionOrder::class)->cancel($cancelled, null, 'test');

    $today = CarbonImmutable::today();
    $r = app(ReportService::class);

    expect($r->salesByDay($today, $today))->toBe([['day' => $today->toDateString(), 'orders' => 2, 'net_cents' => 13_300]])
        ->and(array_column($r->topProducts($today, $today), 'sku'))->toBe(['BOLT-1', 'GLOVE-1']);
});

it('invalidates cached reports when an order changes', function () {
    $today = CarbonImmutable::today();
    $r = app(ReportService::class);
    $v = ReportCache::version();

    expect($r->salesByDay($today, $today))->toBe([]);
    ($this->place)(['BOLT-1' => 1]);

    expect(ReportCache::version())->toBeGreaterThan($v)
        ->and($r->salesByDay($today, $today)[0]['orders'])->toBe(1);
});

it('buckets open receivables by days past due', function () {
    $move = app(TransitionOrder::class);
    foreach ([0, 10, 45, 90] as $daysLate) {
        $o = $move->ship($move->startPicking(($this->place)(['GLOVE-1' => 1]), null), null);
        Invoice::query()->where('order_id', $o->id)->update(['due_on' => now()->subDays($daysLate)->toDateString()]);
    }
    $each = Invoice::query()->value('total_cents');

    expect(app(ReportService::class)->receivablesAging(CarbonImmutable::today()))
        ->toBe(['current' => $each, 'd1_30' => $each, 'd31_60' => $each, 'd61_plus' => $each]);
});

it('serves the sales report over the API with validation', function () {
    ($this->place)(['BOLT-1' => 1]);
    actingWithToken($this->w->staff['sales'], ['reports:read']);
    $today = now()->toDateString();

    $this->getJson("/api/v1/reports/sales?from={$today}&to={$today}")
        ->assertOk()
        ->assertJsonPath('by_day.0.orders', 1)
        ->assertJsonPath('top_products.0.sku', 'BOLT-1');

    $this->getJson('/api/v1/reports/sales?from=2020-01-01&to=2026-01-01')->assertStatus(422);
    $this->getJson('/api/v1/reports/receivables')->assertOk()->assertJsonStructure(['current', 'd1_30', 'd31_60', 'd61_plus']);
});
