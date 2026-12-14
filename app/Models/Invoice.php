<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $order_id
 * @property int $customer_id
 * @property string $status
 * @property int $total_cents
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property Carbon|null $paid_at
 * @property string|null $pdf_path
 * @property-read Order $order
 * @property-read Customer $customer
 */
#[Fillable(['number', 'order_id', 'customer_id', 'status', 'total_cents', 'issued_on', 'due_on', 'paid_at', 'pdf_path'])]
class Invoice extends Model
{
    public const ISSUED = 'issued';

    public const PAID = 'paid';

    public const VOID = 'void';

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'paid_at' => 'datetime', 'total_cents' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function isOverdue(): bool
    {
        return $this->status === self::ISSUED && $this->due_on->isPast();
    }
}
