<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\InvoiceResource;
use App\Jobs\GenerateInvoicePdf;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    /** List invoices. Newest first, cursor paginated. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:issued,paid,void'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $user = $request->user();

        return InvoiceResource::collection(Invoice::query()
            ->when($user?->customer_id !== null, fn ($q) => $q->where('customer_id', $user?->customer_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->value()))
            ->orderByDesc('id')
            ->cursorPaginate($request->integer('per_page', 25)));
    }

    /**
     * Download the invoice PDF.
     *
     * 202 with Retry-After while the PDF is still being made.
     */
    public function pdf(string $number): Response
    {
        $invoice = Invoice::query()->where('number', $number)->firstOrFail();
        Gate::authorize('view', $invoice);

        if ($invoice->pdf_path === null) {
            GenerateInvoicePdf::dispatch($invoice->id); // unique job: repeat calls do not pile up

            return response()->json(['status' => 'pending'], 202, ['Retry-After' => '5']);
        }

        return Storage::disk('invoices')->download($invoice->pdf_path, $invoice->number.'.pdf', ['Content-Type' => 'application/pdf']);
    }
}
