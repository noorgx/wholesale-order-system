<?php

namespace App\Http\Requests\Api;

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->customer_id !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.PlaceOrder::MAX_LINES],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'po_number' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toData(): PlaceOrderData
    {
        /** @var list<array{sku: string, qty: int|string}> $lines */
        $lines = $this->validated('lines');
        $user = $this->user();

        return new PlaceOrderData(
            customerId: (int) $user?->customer_id,
            userId: (int) $user?->id,
            lines: array_map(fn (array $l) => new PlaceOrderLine((string) $l['sku'], (int) $l['qty']), $lines),
            poNumber: $this->validated('po_number'),
            notes: $this->validated('notes'),
        );
    }
}
