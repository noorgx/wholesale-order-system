<?php

declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Inventory\InsufficientStock;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Every stock change is one conditional UPDATE plus a ledger row.
 * The WHERE clause is the guard: no row locks held across the request,
 * and two buyers can never reserve the same unit.
 */
final class StockService
{
    public function reserve(int $stockLevelId, int $qty, int $orderId, string $sku): void
    {
        $updated = DB::update(
            'UPDATE stock_levels SET reserved = reserved + ?, updated_at = ? WHERE id = ? AND on_hand - reserved >= ?',
            [$qty, now(), $stockLevelId, $qty],
        );

        if ($updated === 0) {
            $level = StockLevel::query()->findOrFail($stockLevelId);
            throw new InsufficientStock([$sku => ['requested' => $qty, 'available' => max(0, $level->available)]]);
        }

        $this->ledger($stockLevelId, 'reserve', 0, $qty, $orderId);
    }

    /** Give back everything an open order holds. */
    public function release(Order $order, ?int $userId): void
    {
        foreach ($this->allocations($order) as $a) {
            DB::update('UPDATE stock_levels SET reserved = reserved - ?, updated_at = ? WHERE id = ? AND reserved >= ?', [$a->qty, now(), $a->stock_level_id, $a->qty]);
            $this->ledger($a->stock_level_id, 'release', 0, -$a->qty, $order->id, $userId);
        }
    }

    /** Goods leave: on hand and reserved both go down. */
    public function ship(Order $order, ?int $userId): void
    {
        foreach ($this->allocations($order) as $a) {
            DB::update('UPDATE stock_levels SET on_hand = on_hand - ?, reserved = reserved - ?, updated_at = ? WHERE id = ? AND reserved >= ? AND on_hand >= ?', [$a->qty, $a->qty, now(), $a->stock_level_id, $a->qty, $a->qty]);
            $this->ledger($a->stock_level_id, 'ship', -$a->qty, -$a->qty, $order->id, $userId);
        }
    }

    public function receive(int $stockLevelId, int $qty, ?int $userId, ?string $note = null): void
    {
        if ($qty < 1) {
            throw new InvalidArgumentException('Receipt quantity must be positive');
        }
        DB::transaction(function () use ($stockLevelId, $qty, $userId, $note) {
            DB::update('UPDATE stock_levels SET on_hand = on_hand + ?, updated_at = ? WHERE id = ?', [$qty, now(), $stockLevelId]);
            $this->ledger($stockLevelId, 'receipt', $qty, 0, null, $userId, $note);
        });
    }

    /** Stock count correction. Cannot go below what is already reserved. */
    public function adjust(int $stockLevelId, int $delta, ?int $userId, string $note): void
    {
        DB::transaction(function () use ($stockLevelId, $delta, $userId, $note) {
            $updated = DB::update(
                'UPDATE stock_levels SET on_hand = on_hand + ?, updated_at = ? WHERE id = ? AND on_hand + ? >= reserved',
                [$delta, now(), $stockLevelId, $delta],
            );
            if ($updated === 0) {
                throw new InvalidArgumentException('Adjustment would put on-hand below reserved stock');
            }
            $this->ledger($stockLevelId, 'adjust', $delta, 0, null, $userId, $note);
        });
    }

    /** @return Collection<int, OrderAllocation> */
    private function allocations(Order $order): Collection
    {
        return $order->lines()->with('allocations')->get()
            ->flatMap(fn ($line) => $line->allocations)
            ->sortBy('stock_level_id')
            ->values();
    }

    private function ledger(int $stockLevelId, string $type, int $onHand, int $reserved, ?int $orderId, ?int $userId = null, ?string $note = null): void
    {
        $level = StockLevel::query()->select(['product_id', 'warehouse_id'])->findOrFail($stockLevelId);
        StockMovement::create([
            'product_id' => $level->product_id,
            'warehouse_id' => $level->warehouse_id,
            'type' => $type,
            'on_hand_delta' => $onHand,
            'reserved_delta' => $reserved,
            'order_id' => $orderId,
            'user_id' => $userId,
            'note' => $note,
        ]);
    }
}
