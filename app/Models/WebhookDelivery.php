<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $outbox_id
 * @property int $customer_id
 * @property string $event
 * @property string $status
 * @property int $attempts
 * @property int|null $last_http_status
 * @property string|null $last_error
 * @property Carbon|null $delivered_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 */
#[Fillable(['outbox_id', 'customer_id', 'event', 'status', 'attempts', 'last_http_status', 'last_error', 'delivered_at'])]
class WebhookDelivery extends Model
{
    protected function casts(): array
    {
        return ['delivered_at' => 'datetime', 'attempts' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}
