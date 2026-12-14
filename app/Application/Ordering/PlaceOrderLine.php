<?php

declare(strict_types=1);

namespace App\Application\Ordering;

final readonly class PlaceOrderLine
{
    public function __construct(public string $sku, public int $qty) {}
}
