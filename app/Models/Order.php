<?php

namespace App\Models;

use App\Domain\Ordering\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $customer_id
 * @property int $placed_by_id
 * @property OrderStatus $status
 * @property string|null $po_number
 * @property string|null $notes
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property int $version
 * @property Carbon $placed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $cancelled_at
 * @property-read string $number
 * @property-read Customer $customer
 * @property-read User $placedBy
 * @property-read Collection<int, OrderLine> $lines
 * @property-read Collection<int, OrderStatusHistory> $history
 * @property-read Invoice|null $invoice
 */
#[Fillable(['customer_id', 'placed_by_id', 'status', 'po_number', 'notes', 'subtotal_cents', 'discount_cents', 'tax_cents', 'total_cents', 'placed_at'])]
class Order extends Model
{
    use HasUlids;

    /** @var array<string, mixed> */
    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'placed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function getNumberAttribute(): string
    {
        return 'SO-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_id');
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
