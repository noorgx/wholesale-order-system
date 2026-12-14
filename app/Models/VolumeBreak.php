<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property int $price_tier_id
 * @property int $min_qty
 * @property int $unit_price_cents
 */
#[Fillable(['product_id', 'price_tier_id', 'min_qty', 'unit_price_cents'])]
class VolumeBreak extends Model
{
    protected function casts(): array
    {
        return ['min_qty' => 'integer', 'unit_price_cents' => 'integer'];
    }

    /** @return BelongsTo<PriceTier, $this> */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class, 'price_tier_id');
    }
}
