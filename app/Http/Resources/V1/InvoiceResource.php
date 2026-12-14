<?php

namespace App\Http\Resources\V1;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Invoice $resource */
class InvoiceResource extends JsonResource
{
    /**
     * @return array{number: string, status: string, overdue: bool, total_cents: int, currency: string, issued_on: string, due_on: string, paid_at: string|null, pdf_ready: bool}
     */
    public function toArray(Request $request): array
    {
        $i = $this->resource;

        return [
            'number' => $i->number,
            'status' => $i->status,
            'overdue' => $i->isOverdue(),
            'total_cents' => $i->total_cents,
            'currency' => (string) config('wholesale.currency'),
            'issued_on' => $i->issued_on->toDateString(),
            'due_on' => $i->due_on->toDateString(),
            'paid_at' => $i->paid_at?->toIso8601String(),
            'pdf_ready' => $i->pdf_path !== null,
        ];
    }
}
