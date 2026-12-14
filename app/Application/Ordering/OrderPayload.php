<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use App\Models\Order;

/** The event body for outbox messages and webhooks. Versioned: see contracts/asyncapi.yaml. */
final class OrderPayload
{
    /** @return array<string, mixed> */
    public static function from(Order $order): array
    {
        return [
            'schema' => 'order.v1',
            'id' => $order->public_id,
            'number' => $order->number,
            'customer_id' => $order->customer_id,
            'status' => $order->status->value,
            'po_number' => $order->po_number,
            'currency' => config('wholesale.currency'),
            'total_cents' => $order->total_cents,
            'lines' => $order->lines->map(fn ($l) => ['sku' => $l->sku, 'qty' => $l->qty, 'unit_cents' => $l->unit_cents])->all(),
        ];
    }
}
