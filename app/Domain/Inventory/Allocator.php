<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Splits a quantity across warehouses. The preferred warehouse goes first, then
 * the others by most stock, so a line ships from as few places as possible.
 */
final class Allocator
{
    /**
     * @param  list<Availability>  $stock
     * @return list<Allocation>|null null when total stock is short
     */
    public function allocate(int $qty, array $stock, ?int $preferredWarehouseId = null): ?array
    {
        $total = array_sum(array_map(fn (Availability $a) => max(0, $a->available), $stock));
        if ($qty > $total) {
            return null;
        }

        usort($stock, function (Availability $a, Availability $b) use ($preferredWarehouseId): int {
            $pa = $a->warehouseId === $preferredWarehouseId ? 0 : 1;
            $pb = $b->warehouseId === $preferredWarehouseId ? 0 : 1;

            return [$pa, $b->available, $a->warehouseId] <=> [$pb, $a->available, $b->warehouseId];
        });

        // A single warehouse that can take the whole line beats a split.
        foreach ($stock as $s) {
            if ($s->available >= $qty) {
                return [new Allocation($s->warehouseId, $qty)];
            }
        }

        $left = $qty;
        $out = [];
        foreach ($stock as $s) {
            if ($left === 0) {
                break;
            }
            $take = min($left, max(0, $s->available));
            if ($take > 0) {
                $out[] = new Allocation($s->warehouseId, $take);
                $left -= $take;
            }
        }

        return $out;
    }
}
