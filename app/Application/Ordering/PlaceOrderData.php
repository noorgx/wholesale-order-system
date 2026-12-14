<?php

declare(strict_types=1);

namespace App\Application\Ordering;

final readonly class PlaceOrderData
{
    /**
     * @param  list<PlaceOrderLine>  $lines
     */
    public function __construct(
        public int $customerId,
        public int $userId,
        public array $lines,
        public ?string $poNumber = null,
        public ?string $notes = null,
    ) {}

    /**
     * Same SKU twice becomes one line.
     *
     * @return array<string, int>
     */
    public function quantitiesBySku(): array
    {
        $out = [];
        foreach ($this->lines as $line) {
            $out[$line->sku] = ($out[$line->sku] ?? 0) + $line->qty;
        }
        ksort($out);

        return $out;
    }
}
