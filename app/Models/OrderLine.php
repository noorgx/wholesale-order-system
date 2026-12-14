<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property string $sku
 * @property string $name
 * @property int $qty
 * @property int $list_unit_cents
 * @property int $unit_cents
 * @property int $net_cents
 * @property int $tax_rate_bps
 * @property int $tax_cents
 * @property string $price_rule
 * @property-read Collection<int, OrderAllocation> $allocations
 */
#[Fillable(['order_id', 'product_id', 'sku', 'name', 'qty', 'list_unit_cents', 'unit_cents', 'net_cents', 'tax_rate_bps', 'tax_cents', 'price_rule'])]
class OrderLine extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['qty' => 'integer', 'list_unit_cents' => 'integer', 'unit_cents' => 'integer', 'net_cents' => 'integer', 'tax_rate_bps' => 'integer', 'tax_cents' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderAllocation::class);
    }
}
