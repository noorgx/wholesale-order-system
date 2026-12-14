<?php

use App\Domain\Inventory\Allocation;
use App\Domain\Inventory\Allocator;
use App\Domain\Inventory\Availability;

function alloc(array $out): array
{
    return array_map(fn (Allocation $a) => [$a->warehouseId, $a->qty], $out);
}

beforeEach(fn () => $this->a = new Allocator);

it('ships from the preferred warehouse when it has enough', function () {
    $out = $this->a->allocate(5, [new Availability(1, 100), new Availability(2, 10)], 2);
    expect(alloc($out))->toBe([[2, 5]]);
});

it('prefers one other warehouse over a split', function () {
    $out = $this->a->allocate(20, [new Availability(1, 100), new Availability(2, 10)], 2);
    expect(alloc($out))->toBe([[1, 20]]);
});

it('splits preferred first, then the largest', function () {
    $out = $this->a->allocate(25, [new Availability(1, 8), new Availability(2, 10), new Availability(3, 12)], 1);
    expect(alloc($out))->toBe([[1, 8], [3, 12], [2, 5]]);
});

it('returns null when total stock is short', function () {
    expect($this->a->allocate(30, [new Availability(1, 10), new Availability(2, 10)]))->toBeNull();
});

it('ignores negative availability', function () {
    $out = $this->a->allocate(5, [new Availability(1, -3), new Availability(2, 5)]);
    expect(alloc($out))->toBe([[2, 5]]);
});

it('always allocates exactly the quantity asked', function () {
    mt_srand(11);
    for ($i = 0; $i < 300; $i++) {
        $stock = [];
        for ($w = 1; $w <= mt_rand(1, 4); $w++) {
            $stock[] = new Availability($w, mt_rand(0, 50));
        }
        $qty = mt_rand(1, 120);
        $out = $this->a->allocate($qty, $stock, mt_rand(1, 4));
        $total = array_sum(array_map(fn ($s) => $s->available, $stock));
        if ($qty > $total) {
            expect($out)->toBeNull();

            continue;
        }
        expect(array_sum(array_map(fn ($a) => $a->qty, $out)))->toBe($qty);
        foreach ($out as $a) {
            $have = collect($stock)->firstWhere('warehouseId', $a->warehouseId)->available;
            expect($a->qty)->toBeLessThanOrEqual($have);
        }
    }
});
