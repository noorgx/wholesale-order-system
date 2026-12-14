<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property string $type
 * @property int $on_hand_delta
 * @property int $reserved_delta
 * @property int|null $order_id
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon $created_at
 */
#[Fillable(['product_id', 'warehouse_id', 'type', 'on_hand_delta', 'reserved_delta', 'order_id', 'user_id', 'note'])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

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
