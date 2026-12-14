<?php

namespace App\Http\Resources\V1;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Order $resource */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $o = $this->resource;

        return [
            'id' => $o->public_id,
            'number' => $o->number,
            'status' => $o->status->value,
            'version' => $o->version,
            'po_number' => $o->po_number,
            'notes' => $o->notes,
            'currency' => (string) config('wholesale.currency'),
            'subtotal_cents' => $o->subtotal_cents,
            'discount_cents' => $o->discount_cents,
            'tax_cents' => $o->tax_cents,
            'total_cents' => $o->total_cents,
            'placed_at' => $o->placed_at->toIso8601String(),
            'shipped_at' => $o->shipped_at?->toIso8601String(),
            'cancelled_at' => $o->cancelled_at?->toIso8601String(),
            'lines' => OrderLineResource::collection($this->whenLoaded('lines')),
            'invoice' => $this->whenLoaded('invoice', fn () => $o->invoice === null ? null : new InvoiceResource($o->invoice)),
        ];
    }
}
