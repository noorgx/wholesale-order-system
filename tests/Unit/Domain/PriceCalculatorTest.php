<?php

use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\VolumeBreak;
use App\Domain\Shared\Money;

beforeEach(fn () => $this->calc = new PriceCalculator);

it('uses the list price with no tier and no breaks', function () {
    $p = $this->calc->price(new Money(1000), 3, 0, [], 1900);

    expect($p->unit->cents)->toBe(1000)
        ->and($p->net->cents)->toBe(3000)
        ->and($p->tax->cents)->toBe(570)
        ->and($p->gross->cents)->toBe(3570)
        ->and($p->rule)->toBe('list');
});

it('applies the tier discount, rounding half up', function () {
    // 999 * 12.5% = 124.875 -> 125 off
    $p = $this->calc->price(new Money(999), 1, 1250, [], 0);

    expect($p->unit->cents)->toBe(874)->and($p->rule)->toBe('tier');
});

it('takes the best volume break the quantity reaches', function () {
    $breaks = [new VolumeBreak(10, new Money(900)), new VolumeBreak(50, new Money(800))];

    expect($this->calc->price(new Money(1000), 9, 0, $breaks, 0)->unit->cents)->toBe(1000)
        ->and($this->calc->price(new Money(1000), 10, 0, $breaks, 0)->rule)->toBe('volume:10')
        ->and($this->calc->price(new Money(1000), 60, 0, $breaks, 0)->unit->cents)->toBe(800);
});

it('keeps the tier price when it beats the volume break', function () {
    $p = $this->calc->price(new Money(1000), 20, 2000, [new VolumeBreak(10, new Money(900))], 0);

    expect($p->unit->cents)->toBe(800)->and($p->rule)->toBe('tier')
        ->and($p->discount()->cents)->toBe(4000);
});

it('rejects a zero quantity and a discount over 100%', function () {
    expect(fn () => $this->calc->price(new Money(1000), 0, 0, [], 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->calc->price(new Money(1000), 1, 10001, [], 0))->toThrow(InvalidArgumentException::class);
});

it('never prices below zero or above list for any input', function () {
    mt_srand(7);
    for ($i = 0; $i < 500; $i++) {
        $list = mt_rand(1, 1_000_000);
        $p = $this->calc->price(new Money($list), mt_rand(1, 1000), mt_rand(0, 10000), [new VolumeBreak(mt_rand(1, 500), new Money(mt_rand(0, $list)))], mt_rand(0, 2500));
        expect($p->unit->cents)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($list)
            ->and($p->gross->cents)->toBe($p->net->cents + $p->tax->cents);
    }
});
