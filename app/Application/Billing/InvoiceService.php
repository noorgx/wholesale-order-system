<?php

declare(strict_types=1);

namespace App\Application\Billing;

use App\Application\Outbox\Outbox;
use App\Domain\Billing\InvoiceNumber;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

final class InvoiceService
{
    public function __construct(private readonly Outbox $outbox) {}

    /** Called inside the ship transaction. Numbers are gapless per year. */
    public function issueFor(Order $order): Invoice
    {
        $existing = Invoice::query()->where('order_id', $order->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $issued = now()->toImmutable();
        $year = (int) $issued->format('Y');

        DB::table('invoice_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        $row = DB::table('invoice_sequences')->where('year', $year)->lockForUpdate()->first();
        $next = (int) $row->last_number + 1;
        DB::table('invoice_sequences')->where('year', $year)->update(['last_number' => $next]);

        $invoice = Invoice::create([
            'number' => InvoiceNumber::format($year, $next),
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'status' => Invoice::ISSUED,
            'total_cents' => $order->total_cents,
            'issued_on' => $issued->toDateString(),
            'due_on' => InvoiceNumber::dueDate($issued, $order->customer->payment_terms_days)->format('Y-m-d'),
        ]);

        $this->outbox->record('invoice.issued', 'invoice', $invoice->id, self::payload($invoice));

        return $invoice;
    }

    /** @return array<string, mixed> */
    public static function payload(Invoice $invoice): array
    {
        return [
            'schema' => 'invoice.v1',
            'number' => $invoice->number,
            'order_id' => $invoice->order->public_id,
            'customer_id' => $invoice->customer_id,
            'status' => $invoice->status,
            'currency' => config('wholesale.currency'),
            'total_cents' => $invoice->total_cents,
            'issued_on' => $invoice->issued_on->toDateString(),
            'due_on' => $invoice->due_on->toDateString(),
        ];
    }
}
