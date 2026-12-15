<?php

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Ordering\TransitionOrder;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\StockLevelResource\Pages\ListStockLevels;
use App\Filament\Resources\WebhookDeliveryResource\Pages\ListWebhookDeliveries;
use App\Filament\Widgets\KpiOverview;
use App\Filament\Widgets\LowStockTable;
use App\Filament\Widgets\SalesChart;
use App\Jobs\DeliverWebhook;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\WebhookDelivery;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('invoices');
    $this->w = world();
    $this->place = fn (array $lines) => app(PlaceOrder::class)->handle(new PlaceOrderData(
        $this->w->customer->id, $this->w->buyer->id,
        collect($lines)->map(fn ($q, $s) => new PlaceOrderLine($s, $q))->values()->all(),
    ));
});

it('lets sales approve a held order from the order page', function () {
    $this->w->customer->update(['credit_limit_cents' => 1]);
    $order = ($this->place)(['BOLT-1' => 1]);
    $this->actingAs($this->w->staff['sales']);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible('approve')
        ->assertActionHidden('ship')
        ->callAction('approve')
        ->assertNotified('Approved');

    expect($order->refresh()->status->value)->toBe('confirmed');
});

it('lets the warehouse pick and ship, which issues the invoice', function () {
    $order = ($this->place)(['BOLT-1' => 3]);
    $this->actingAs($this->w->staff['warehouse']);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->callAction('pick');
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->callAction('ship');

    expect($order->refresh()->status->value)->toBe('shipped')
        ->and(Invoice::query()->where('order_id', $order->id)->exists())->toBeTrue();
});

it('cancels with a reason and releases stock', function () {
    $order = ($this->place)(['BOLT-1' => 5]);
    $this->actingAs($this->w->staff['admin']);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('cancel', data: ['reason' => 'Customer called']);

    expect($order->refresh()->status->value)->toBe('cancelled')
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(0);
});

it('marks an invoice paid from the invoice list', function () {
    $move = app(TransitionOrder::class);
    $order = $move->ship($move->startPicking(($this->place)(['GLOVE-1' => 1]), null), null);
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
    $this->actingAs($this->w->staff['accounts']);

    Livewire::test(ListInvoices::class)
        ->assertCanSeeTableRecords([$invoice])
        ->callAction(TestAction::make('markPaid')->table($invoice));

    expect($invoice->refresh()->status)->toBe('paid')
        ->and($order->refresh()->status->value)->toBe('completed');
});

it('receives and adjusts stock from the stock list', function () {
    $level = stockOf($this->w->products['TAPE-1'], $this->w->ham);
    $this->actingAs($this->w->staff['warehouse']);

    Livewire::test(ListStockLevels::class)
        ->callAction(TestAction::make('receive')->table($level), data: ['qty' => 20, 'note' => 'PO 77'])
        ->callAction(TestAction::make('adjust')->table($level), data: ['delta' => -3, 'note' => 'damaged']);

    expect($level->refresh()->on_hand)->toBe(22);
});

it('creates a product from euros and gives it a stock row per warehouse', function () {
    $this->actingAs($this->w->staff['sales']);
    $category = Product::query()->value('category'); // the select offers existing categories; the factory picks them at random

    Livewire::test(CreateProduct::class)
        ->fillForm(['sku' => 'NEW-1', 'name' => 'New thing', 'category' => $category, 'unit' => 'each', 'list_price_cents' => '12.34', 'tax_rate_bps' => 700, 'active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $p = Product::query()->where('sku', 'NEW-1')->firstOrFail();
    expect($p->list_price_cents)->toBe(1234)
        ->and(StockLevel::query()->where('product_id', $p->id)->count())->toBe(2);
});

it('writes an audit row when credit terms change', function () {
    $this->actingAs($this->w->staff['sales']);

    Livewire::test(EditCustomer::class, ['record' => $this->w->customer->getRouteKey()])
        ->fillForm(['credit_limit_cents' => '2500.00', 'payment_terms_days' => 45])
        ->call('save')
        ->assertHasNoFormErrors();

    $log = AuditLog::query()->where('subject_type', 'Customer')->where('action', 'updated')->latest('id')->firstOrFail();
    expect($log->user_id)->toBe($this->w->staff['sales']->id)
        ->and($log->changes['credit_limit_cents']['to'])->toBe(250_000)
        ->and($log->changes['payment_terms_days'])->toEqual(['from' => 30, 'to' => 45]); // MySQL JSON reorders keys
});

it('replays a dead webhook delivery', function () {
    Queue::fake();
    $this->w->customer->update(['webhook_url' => 'https://erp.example.com/h', 'webhook_secret' => 'whsec_'.base64_encode(str_repeat('a', 32))]);
    ($this->place)(['BOLT-1' => 1]);
    $delivery = WebhookDelivery::query()->create(['outbox_id' => (string) OutboxMessage::query()->value('id'), 'customer_id' => $this->w->customer->id, 'event' => 'order.placed', 'status' => 'dead', 'attempts' => 10]);
    $this->actingAs($this->w->staff['admin']);

    Livewire::test(ListWebhookDeliveries::class)->callAction(TestAction::make('replay')->table($delivery));

    expect($delivery->refresh()->status)->toBe('pending');
    Queue::assertPushed(DeliverWebhook::class, fn ($job) => $job->deliveryId === $delivery->id);
});

it('renders the dashboard widgets with data', function () {
    ($this->place)(['BOLT-1' => 2]);
    $this->actingAs($this->w->staff['admin']);

    Livewire::test(KpiOverview::class)->assertOk()->assertSee('Net sales, 30 days');
    Livewire::test(SalesChart::class)->assertOk();
    Livewire::test(LowStockTable::class)->assertOk()->assertSee('TAPE-1');
});
