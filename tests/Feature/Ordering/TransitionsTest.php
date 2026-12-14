<?php

use App\Application\Inventory\StockService;
use App\Application\Ordering\ConcurrentUpdate;
use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Ordering\TransitionOrder;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('invoices');
    $this->w = world();
    $this->place = fn (array $lines) => app(PlaceOrder::class)->handle(new PlaceOrderData(
        $this->w->customer->id, $this->w->buyer->id,
        collect($lines)->map(fn ($q, $s) => new PlaceOrderLine($s, $q))->values()->all(),
    ));
});

it('ships: deducts stock, issues a numbered invoice and makes the PDF', function () {
    $order = ($this->place)(['BOLT-1' => 10]);
    actingWithToken($this->w->staff['warehouse'], ['fulfilment', 'orders:read']);

    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => 'pick', 'version' => 1])->assertOk()->assertJsonPath('data.status', 'picking');
    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => 'ship', 'version' => 2])
        ->assertOk()
        ->assertJsonPath('data.status', 'shipped')
        ->assertJsonPath('data.invoice.number', 'INV-'.now()->year.'-000001');

    $stock = stockOf($this->w->products['BOLT-1'], $this->w->ham);
    $invoice = Invoice::query()->firstOrFail();
    expect([$stock->on_hand, $stock->reserved])->toBe([40, 0])
        ->and($invoice->total_cents)->toBe($order->total_cents)
        ->and($invoice->due_on->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and($invoice->pdf_path)->not->toBeNull();
    Storage::disk('invoices')->assertExists($invoice->pdf_path);
    expect(substr(Storage::disk('invoices')->get($invoice->pdf_path), 0, 5))->toBe('%PDF-');
});

it('numbers invoices without gaps', function () {
    $move = app(TransitionOrder::class);
    foreach ([1, 2, 3] as $n) {
        $o = ($this->place)(['GLOVE-1' => 1]);
        $move->ship($move->startPicking($o, null), null);
    }

    expect(Invoice::query()->orderBy('id')->pluck('number')->map(fn ($n) => substr($n, -6))->all())->toBe(['000001', '000002', '000003']);
});

it('cancels and frees the reserved stock', function () {
    $order = ($this->place)(['BOLT-1' => 60]);
    actingWithToken($this->w->buyer);

    $this->postJson("/api/v1/orders/{$order->public_id}/cancel", ['reason' => 'Ordered twice', 'version' => 1])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(0)
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->muc)->reserved)->toBe(0)
        ->and(OutboxMessage::query()->where('type', 'order.cancelled')->exists())->toBeTrue();
});

it('refuses a stale version with 409', function () {
    $order = ($this->place)(['BOLT-1' => 1]);
    actingWithToken($this->w->staff['warehouse'], ['fulfilment']);

    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => 'pick', 'version' => 1])->assertOk();
    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => 'ship', 'version' => 1])
        ->assertStatus(409)->assertJsonPath('type', url('/problems/concurrent-update'));
});

it('refuses an illegal transition with 409', function () {
    $order = ($this->place)(['BOLT-1' => 1]);
    actingWithToken($this->w->staff['warehouse'], ['fulfilment']);

    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => 'ship', 'version' => 1])
        ->assertStatus(409)->assertJsonPath('from', 'confirmed')->assertJsonPath('to', 'shipped');
});

it('lets only the right roles move orders', function (string $role, string $action, int $status) {
    $this->w->customer->update(['credit_limit_cents' => 1]);
    $order = ($this->place)(['BOLT-1' => 1]); // pending approval
    actingWithToken($this->w->staff[$role], ['fulfilment']);

    $this->postJson("/api/v1/orders/{$order->public_id}/transitions", ['action' => $action, 'version' => 1])->assertStatus($status);
})->with([
    ['sales', 'approve', 200],
    ['warehouse', 'approve', 403],
    ['accounts', 'approve', 403],
    ['admin', 'approve', 200],
]);

it('stops a customer cancelling once picking started', function () {
    $order = app(TransitionOrder::class)->startPicking(($this->place)(['BOLT-1' => 1]), null);
    actingWithToken($this->w->buyer);

    $this->postJson("/api/v1/orders/{$order->public_id}/cancel", ['reason' => 'late', 'version' => 2])->assertForbidden();
});

it('completes the order when the invoice is paid', function () {
    $move = app(TransitionOrder::class);
    $order = $move->ship($move->startPicking(($this->place)(['BOLT-1' => 1]), null), null);

    $move->markPaid($order->invoice()->firstOrFail(), $this->w->staff['accounts']->id);

    expect($order->refresh()->status->value)->toBe('completed')
        ->and(Invoice::query()->first()->status)->toBe('paid')
        ->and(fn () => $move->markPaid(Invoice::query()->firstOrFail(), null))->toThrow(ConcurrentUpdate::class);
});

it('cancels orders left on hold past the window', function () {
    $this->w->customer->update(['credit_limit_cents' => 1]);
    $old = ($this->place)(['BOLT-1' => 5]);
    Order::query()->whereKey($old->id)->update(['placed_at' => now()->subHours(49)]);
    $new = ($this->place)(['BOLT-1' => 5]);

    $this->artisan('orders:expire-held')->expectsOutputToContain('Cancelled 1')->assertSuccessful();

    expect($old->refresh()->status->value)->toBe('cancelled')
        ->and($new->refresh()->status->value)->toBe('pending_approval')
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(5);
});

it('keeps a ledger that adds up to the stock levels', function () {
    $move = app(TransitionOrder::class);
    $a = ($this->place)(['BOLT-1' => 60, 'GLOVE-1' => 3]);
    $b = ($this->place)(['BOLT-1' => 5]);
    $move->ship($move->startPicking($a, null), null);
    $move->cancel($b, null, 'test');

    $sums = StockMovement::query()->selectRaw('product_id, warehouse_id, SUM(on_hand_delta) oh, SUM(reserved_delta) r')->groupBy('product_id', 'warehouse_id')->get();
    foreach ($sums as $s) {
        $level = StockLevel::query()->where(['product_id' => $s->product_id, 'warehouse_id' => $s->warehouse_id])->first();
        expect((int) $s->r)->toBe($level->reserved);
    }
    expect(stockOf($this->w->products['BOLT-1'], $this->w->ham)->on_hand)->toBe(0)
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->muc)->on_hand)->toBe(20);
});

it('adjusts stock down but never below what is reserved', function () {
    $level = stockOf($this->w->products['BOLT-1'], $this->w->ham);
    ($this->place)(['BOLT-1' => 30]);
    $stock = app(StockService::class);

    $stock->adjust($level->id, -15, null, 'count');
    expect($level->refresh()->on_hand)->toBe(35)
        ->and(fn () => $stock->adjust($level->id, -10, null, 'count'))->toThrow(InvalidArgumentException::class);
    expect($level->refresh()->on_hand)->toBe(35);
});

it('lets the database refuse an oversell even if code skips the guard', function () {
    $level = stockOf($this->w->products['TAPE-1'], $this->w->ham);

    expect(fn () => DB::update('UPDATE stock_levels SET reserved = 6 WHERE id = ?', [$level->id]))
        ->toThrow(QueryException::class);
});
