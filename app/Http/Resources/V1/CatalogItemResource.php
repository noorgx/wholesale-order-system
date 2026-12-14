<?php

namespace App\Http\Resources\V1;

use App\Application\Catalog\CatalogItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property CatalogItem $resource */
class CatalogItemResource extends JsonResource
{
    /**
     * @return array{sku: string, name: string, description: string|null, category: string, unit: string, list_price_cents: int, price_cents: int, tax_rate_bps: int, available: int, volume_breaks: list<array{min_qty: int, unit_cents: int}>}
     */
    public function toArray(Request $request): array
    {
        $i = $this->resource;

        return [
            'sku' => $i->sku,
            'name' => $i->name,
            'description' => $i->description,
            'category' => $i->category,
            'unit' => $i->unit,
            'list_price_cents' => $i->listCents,
            'price_cents' => $i->priceCents,
            'tax_rate_bps' => $i->taxRateBps,
            'available' => $i->available,
            'volume_breaks' => $i->breaks,
        ];
    }
}
