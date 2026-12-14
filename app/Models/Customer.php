<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string|null $vat_number
 * @property string $email
 * @property string $billing_address
 * @property int $price_tier_id
 * @property int|null $default_warehouse_id
 * @property int $credit_limit_cents
 * @property int $payment_terms_days
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 * @property-read PriceTier $priceTier
 * @property-read Collection<int, User> $users
 */
#[Fillable(['name', 'vat_number', 'email', 'billing_address', 'price_tier_id', 'default_warehouse_id', 'credit_limit_cents', 'payment_terms_days', 'webhook_url', 'webhook_secret'])]
#[Hidden(['webhook_secret'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['webhook_secret' => 'encrypted', 'credit_limit_cents' => 'integer', 'payment_terms_days' => 'integer'];
    }

    /** @return BelongsTo<PriceTier, $this> */
    public function priceTier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
