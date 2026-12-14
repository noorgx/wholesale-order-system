<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property string $category
 * @property string $unit
 * @property int $list_price_cents
 * @property int $tax_rate_bps
 * @property bool $active
 * @property Carbon|null $updated_at
 * @property-read Collection<int, StockLevel> $stockLevels
 * @property-read Collection<int, VolumeBreak> $volumeBreaks
 */
#[Fillable(['sku', 'name', 'description', 'category', 'unit', 'list_price_cents', 'tax_rate_bps', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['active' => 'boolean', 'list_price_cents' => 'integer', 'tax_rate_bps' => 'integer'];
    }

    /** @return HasMany<StockLevel, $this> */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /** @return HasMany<VolumeBreak, $this> */
    public function volumeBreaks(): HasMany
    {
        return $this->hasMany(VolumeBreak::class);
    }
}
