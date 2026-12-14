<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;

final readonly class VolumeBreak
{
    public function __construct(public int $minQty, public Money $unitPrice) {}
}
