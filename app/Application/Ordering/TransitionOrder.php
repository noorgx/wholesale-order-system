<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use App\Application\Billing\InvoiceService;
use App\Application\Inventory\StockService;
use App\Application\Outbox\Outbox;
use App\Application\Reports\ReportCache;
use App\Domain\Ordering\IllegalTransition;
use App\Domain\Ordering\OrderStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Support\Facades\DB;

/**
 * All order status changes go through here. Optimistic locking on orders.version:
 * a stale screen gets ConcurrentUpdate instead of overwriting someone else's change.
 */
final class TransitionOrder
{
    public function __construct(
        private readonly StockService $stock,
        private readonly InvoiceService $invoices,
        private readonly Outbox $outbox,
    ) {}

    public function approve(Order $order, ?int $userId, ?int $expectedVersion = null): Order
    {
        return $this->move($order, OrderStatus::Confirmed, $userId, 'Credit approved', $expectedVersion);
    }

    public function startPicking(Order $order, ?int $userId, ?int $expectedVersion = null): Order
    {
        return $this->move($order, OrderStatus::Picking, $userId, null, $expectedVersion);
    }

    public function ship(Order $order, ?int $userId, ?int $expectedVersion = null): Order
    {
        return $this->move($order, OrderStatus::Shipped, $userId, null, $expectedVersion, function (Order $o) use ($userId) {
            $this->stock->ship($o, $userId);
            $this->invoices->issueFor($o);
        });
    }

    public function cancel(Order $order, ?int $userId, string $reason, ?int $expectedVersion = null): Order
    {
        return $this->move($order, OrderStatus::Cancelled, $userId, $reason, $expectedVersion, function (Order $o) use ($userId) {
            $this->stock->release($o, $userId);
        });
    }

    public function markPaid(Invoice $invoice, ?int $userId): Invoice
    {
        DB::transaction(function () use ($invoice, $userId) {
            $updated = Invoice::query()->whereKey($invoice->id)->where('status', Invoice::ISSUED)->update(['status' => Invoice::PAID, 'paid_at' => now()]);
            if ($updated === 0) {
                throw new ConcurrentUpdate("Invoice {$invoice->number}");
            }
            $invoice->refresh();
            $this->outbox->record('invoice.paid', 'invoice', $invoice->id, InvoiceService::payload($invoice));
            $this->move($invoice->order, OrderStatus::Completed, $userId, "Invoice {$invoice->number} paid");
        });

        return $invoice->refresh();
    }

    /**
     * @param  (callable(Order): void)|null  $effects  runs in the same transaction
     */
    private function move(Order $order, OrderStatus $to, ?int $userId, ?string $reason, ?int $expectedVersion = null, ?callable $effects = null): Order
    {
        $from = $order->status;
        if (! $from->canMoveTo($to)) {
            throw new IllegalTransition($from, $to);
        }
        $version = $expectedVersion ?? $order->version;

        DB::transaction(function () use ($order, $from, $to, $userId, $reason, $version, $effects) {
            $stamp = match ($to) {
                OrderStatus::Shipped => ['shipped_at' => now()],
                OrderStatus::Cancelled => ['cancelled_at' => now()],
                default => [],
            };
            $updated = Order::query()
                ->whereKey($order->id)
                ->where('version', $version)
                ->where('status', $from->value)
                ->update(['status' => $to->value, 'version' => $version + 1, 'updated_at' => now()] + $stamp);

            if ($updated === 0) {
                throw new ConcurrentUpdate("Order {$order->number}");
            }

            $order->refresh();
            if ($effects !== null) {
                $effects($order);
            }

            OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => $from->value, 'to_status' => $to->value, 'user_id' => $userId, 'reason' => $reason]);
            $this->outbox->record('order.'.$to->value, 'order', $order->id, OrderPayload::from($order->load('lines')));
        });

        DB::afterCommit(fn () => ReportCache::bump());

        return $order->refresh();
    }
}
