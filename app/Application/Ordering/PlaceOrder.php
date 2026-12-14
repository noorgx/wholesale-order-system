<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use App\Application\Inventory\StockService;
use App\Application\Outbox\Outbox;
use App\Application\Reports\ReportCache;
use App\Domain\Inventory\Allocator;
use App\Domain\Inventory\Availability;
use App\Domain\Inventory\InsufficientStock;
use App\Domain\Ordering\CreditPolicy;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Pricing\LinePrice;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\VolumeBreak;
use App\Domain\Shared\Money;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\StockLevel;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class PlaceOrder
{
    public const MAX_LINES = 200;

    public function __construct(
        private readonly PriceCalculator $prices,
        private readonly Allocator $allocator,
        private readonly CreditPolicy $credit,
        private readonly StockService $stock,
        private readonly Outbox $outbox,
    ) {}

    public function handle(PlaceOrderData $data): Order
    {
        $qtyBySku = $data->quantitiesBySku();
        if ($qtyBySku === [] || count($qtyBySku) > self::MAX_LINES) {
            throw new InvalidArgumentException('An order needs 1 to '.self::MAX_LINES.' lines');
        }

        $order = DB::transaction(function () use ($data, $qtyBySku): Order {
            // Serialises orders per customer so two orders cannot both pass the credit check.
            $customer = Customer::query()->with('priceTier')->lockForUpdate()->findOrFail($data->customerId);

            $products = Product::query()
                ->where('active', true)
                ->whereIn('sku', array_keys($qtyBySku))
                ->with(['volumeBreaks' => fn ($q) => $q->where('price_tier_id', $customer->price_tier_id)->orderBy('min_qty')])
                ->get()
                ->keyBy('sku');

            $missing = array_values(array_diff(array_keys($qtyBySku), $products->keys()->all()));
            if ($missing !== []) {
                throw new UnknownProducts($missing);
            }

            /** @var array<string, LinePrice> $priced */
            $priced = [];
            foreach ($qtyBySku as $sku => $qty) {
                $p = $products[$sku];
                $breaks = array_values($p->volumeBreaks->map(fn ($b) => new VolumeBreak($b->min_qty, new Money($b->unit_price_cents)))->all());
                $priced[$sku] = $this->prices->price(new Money($p->list_price_cents), $qty, $customer->priceTier->discount_bps, $breaks, $p->tax_rate_bps);
            }

            $plan = $this->plan($qtyBySku, $products->mapWithKeys(fn ($p) => [$p->sku => $p->id])->all(), $customer->default_warehouse_id);

            $subtotal = Money::zero();
            $discount = Money::zero();
            $tax = Money::zero();
            foreach ($priced as $line) {
                $subtotal = $subtotal->plus($line->net);
                $discount = $discount->plus($line->discount());
                $tax = $tax->plus($line->tax);
            }
            $total = $subtotal->plus($tax);

            $status = $this->credit->initialStatus(new Money($customer->credit_limit_cents), $this->exposure($customer->id), $total);

            $order = Order::create([
                'customer_id' => $customer->id,
                'placed_by_id' => $data->userId,
                'status' => $status,
                'po_number' => $data->poNumber,
                'notes' => $data->notes,
                'subtotal_cents' => $subtotal->cents,
                'discount_cents' => $discount->cents,
                'tax_cents' => $tax->cents,
                'total_cents' => $total->cents,
                'placed_at' => now(),
            ]);

            $lineIds = [];
            foreach ($priced as $sku => $line) {
                $lineIds[$sku] = OrderLine::create([
                    'order_id' => $order->id,
                    'product_id' => $products[$sku]->id,
                    'sku' => $sku,
                    'name' => $products[$sku]->name,
                    'qty' => $line->qty,
                    'list_unit_cents' => $line->listUnit->cents,
                    'unit_cents' => $line->unit->cents,
                    'net_cents' => $line->net->cents,
                    'tax_rate_bps' => $line->taxRateBps,
                    'tax_cents' => $line->tax->cents,
                    'price_rule' => $line->rule,
                ])->id;
            }

            // Reserve in stock_level id order on every request: no lock-order deadlocks.
            usort($plan, fn ($a, $b) => $a['stock_level_id'] <=> $b['stock_level_id']);
            foreach ($plan as $step) {
                $this->stock->reserve($step['stock_level_id'], $step['qty'], $order->id, $step['sku']);
                OrderAllocation::create(['order_line_id' => $lineIds[$step['sku']], 'stock_level_id' => $step['stock_level_id'], 'qty' => $step['qty']]);
            }

            OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => null, 'to_status' => $status->value, 'user_id' => $data->userId, 'reason' => $status === OrderStatus::PendingApproval ? 'Over credit limit' : null]);

            $this->outbox->record('order.placed', 'order', $order->id, OrderPayload::from($order->load('lines', 'customer')));

            return $order;
        }, attempts: 3);

        DB::afterCommit(fn () => ReportCache::bump());

        return $order;
    }

    /**
     * @param  array<string, int>  $qtyBySku
     * @param  array<string, int>  $productIds
     * @return list<array{sku: string, stock_level_id: int, qty: int}>
     */
    private function plan(array $qtyBySku, array $productIds, ?int $preferredWarehouse): array
    {
        $levels = StockLevel::query()->whereIn('product_id', array_values($productIds))->get()->groupBy('product_id');

        $plan = [];
        $shortages = [];
        foreach ($qtyBySku as $sku => $qty) {
            $rows = $levels->get($productIds[$sku], collect());
            $stock = array_values($rows->map(fn (StockLevel $l) => new Availability($l->warehouse_id, $l->available))->all());
            $allocations = $this->allocator->allocate($qty, $stock, $preferredWarehouse);
            if ($allocations === null) {
                $shortages[$sku] = ['requested' => $qty, 'available' => (int) $rows->sum(fn (StockLevel $l) => max(0, $l->available))];

                continue;
            }
            foreach ($allocations as $a) {
                $plan[] = ['sku' => $sku, 'stock_level_id' => $rows->firstWhere('warehouse_id', $a->warehouseId)->id, 'qty' => $a->qty];
            }
        }

        if ($shortages !== []) {
            throw new InsufficientStock($shortages);
        }

        return $plan;
    }

    /** Unpaid exposure: every open order, shipped ones included until the invoice is paid. */
    private function exposure(int $customerId): Money
    {
        $open = array_map(fn (OrderStatus $s) => $s->value, [OrderStatus::PendingApproval, OrderStatus::Confirmed, OrderStatus::Picking, OrderStatus::Shipped]);

        return new Money((int) Order::query()->where('customer_id', $customerId)->whereIn('status', $open)->sum('total_cents'));
    }
}
