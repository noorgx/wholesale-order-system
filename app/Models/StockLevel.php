<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $on_hand
 * @property int $reserved
 * @property int $reorder_point
 * @property-read int $available
 * @property-read Product $product
 * @property-read Warehouse $warehouse
 */
#[Fillable(['product_id', 'warehouse_id', 'on_hand', 'reserved', 'reorder_point'])]
class StockLevel extends Model
{
    protected function casts(): array
    {
        return ['on_hand' => 'integer', 'reserved' => 'integer', 'reorder_point' => 'integer'];
    }

    public function getAvailableAttribute(): int
    {
        return $this->on_hand - $this->reserved;
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
