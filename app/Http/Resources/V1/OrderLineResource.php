<?php

namespace App\Http\Resources\V1;

use App\Models\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property OrderLine $resource */
class OrderLineResource extends JsonResource
{
    /**
     * @return array{sku: string, name: string, qty: int, list_unit_cents: int, unit_cents: int, net_cents: int, tax_rate_bps: int, tax_cents: int, price_rule: string}
     */
    public function toArray(Request $request): array
    {
        $l = $this->resource;

        return [
            'sku' => $l->sku,
            'name' => $l->name,
            'qty' => $l->qty,
            'list_unit_cents' => $l->list_unit_cents,
            'unit_cents' => $l->unit_cents,
            'net_cents' => $l->net_cents,
            'tax_rate_bps' => $l->tax_rate_bps,
            'tax_cents' => $l->tax_cents,
            'price_rule' => $l->price_rule,
        ];
    }
}
