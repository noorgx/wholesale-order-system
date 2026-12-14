<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;

final readonly class LinePrice
{
    public function __construct(
        public int $qty,
        public Money $listUnit,
        public Money $unit,
        public Money $net,
        public int $taxRateBps,
        public Money $tax,
        public Money $gross,
        public string $rule,
    ) {}

    public function discount(): Money
    {
        return $this->listUnit->times($this->qty)->minus($this->net);
    }
}
