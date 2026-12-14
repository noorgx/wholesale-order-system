<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_line_id
 * @property int $stock_level_id
 * @property int $qty
 * @property-read StockLevel $stockLevel
 */
#[Fillable(['order_line_id', 'stock_level_id', 'qty'])]
class OrderAllocation extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    /** @return BelongsTo<StockLevel, $this> */
    public function stockLevel(): BelongsTo
    {
        return $this->belongsTo(StockLevel::class);
    }
}
