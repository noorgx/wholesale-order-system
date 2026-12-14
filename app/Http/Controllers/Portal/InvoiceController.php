<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\InvoiceResource;
use App\Jobs\GenerateInvoicePdf;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        $invoices = Invoice::query()->with('order')->where('customer_id', $request->user()->customer_id)->orderByDesc('id')->cursorPaginate(25);

        // Build the order links before the resource collection wraps the page items.
        $orders = $invoices->getCollection()->mapWithKeys(fn (Invoice $i) => [$i->number => ['id' => $i->order->public_id, 'number' => $i->order->number]]);

        return Inertia::render('portal/Invoices', [
            'invoices' => InvoiceResource::collection($invoices),
            'orders' => $orders,
        ]);
    }

    public function download(string $number): HttpResponse
    {
        $invoice = Invoice::query()->where('number', $number)->firstOrFail();
        Gate::authorize('view', $invoice);

        if ($invoice->pdf_path === null) {
            GenerateInvoicePdf::dispatch($invoice->id);
            Inertia::flash('toast', ['type' => 'info', 'message' => 'The PDF is being prepared. Try again in a few seconds.']);

            return back();
        }

        return Storage::disk('invoices')->download($invoice->pdf_path, $invoice->number.'.pdf');
    }
}
