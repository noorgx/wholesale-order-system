<?php

declare(strict_types=1);

namespace App\Application\Catalog;

/** Read model for one product as a given customer sees it. */
final readonly class CatalogItem
{
    /**
     * @param  list<array{min_qty: int, unit_cents: int}>  $breaks
     */
    public function __construct(
        public int $id,
        public string $sku,
        public string $name,
        public ?string $description,
        public string $category,
        public string $unit,
        public int $listCents,
        public int $priceCents,
        public int $taxRateBps,
        public int $available,
        public array $breaks,
    ) {}
}
