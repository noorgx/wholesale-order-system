<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use DomainException;

final class InsufficientStock extends DomainException
{
    /**
     * @param  array<string, array{requested: int, available: int}>  $shortages  keyed by SKU
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('Not enough stock for: '.implode(', ', array_keys($shortages)));
    }
}
