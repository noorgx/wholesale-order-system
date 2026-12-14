<?php

namespace App\Jobs;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class GenerateInvoicePdf implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public int $invoiceId)
    {
        $this->onQueue('documents');
    }

    public function uniqueId(): string
    {
        return (string) $this->invoiceId;
    }

    public function handle(): void
    {
        $invoice = Invoice::query()->with('order.lines', 'customer')->findOrFail($this->invoiceId);
        if ($invoice->pdf_path !== null && Storage::disk('invoices')->exists($invoice->pdf_path)) {
            return;
        }

        $path = sprintf('%s/%s.pdf', $invoice->issued_on->format('Y/m'), $invoice->number);
        $pdf = Pdf::loadView('pdf.invoice', ['invoice' => $invoice, 'order' => $invoice->order, 'customer' => $invoice->customer, 'seller' => config('wholesale.seller')])
            ->setPaper('a4');

        Storage::disk('invoices')->put($path, $pdf->output());
        $invoice->forceFill(['pdf_path' => $path])->save();
    }
}
