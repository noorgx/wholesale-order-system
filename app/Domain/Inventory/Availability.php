<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

final readonly class Availability
{
    public function __construct(public int $warehouseId, public int $available) {}
}
